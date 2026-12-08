<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WorkMode;
use App\Modules\Attendance\Models\AgreementAcceptance;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Support\QrToken;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Notification;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Playwright\Playwright;

beforeEach(function (): void {
    Playwright::setHost('localhost');
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    // A 50 m zone around 19.4326, -99.1332.
    AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
});

afterEach(function (): void {
    Playwright::setHost(null);
});

/** Ana's phone, linked from the link RH sent her, then opening Marcar from the QR of her center's screen. */
function phoneAtThePunchScreen(bool $dark = false): AwaitableWebpage
{
    $enroll = accessLinkPath(test()->ana->id);
    $page = visitPage('worker-access/link', $enroll, $dark, mobile: true, reach: fn (AwaitableWebpage $page) => withFingerprintReader($page));
    linkThePhone($page, test()->ana->id);

    // The test goes on once the screen of Marcar is really there, not while the browser is still settling the navigation.
    return openPath($page, '/me/acme/punch?q='.QrToken::issue(test()->tenant->id, test()->plant->id, CarbonImmutable::now()))
        ->waitForText(', Ana');
}

it('opens the screen of Marcar for a device not known yet with «Identificarme» alone and how to get a key, to open: no steps, no week, no position, no bar (spec 4)', function (bool $dark, bool $mobile): void {
    accessible(visitPage('attendance/punch', '/me/acme/punch', $dark, $mobile)
        ->assertSee('Marcar su jornada')
        ->assertSeeIn('.sticky.bottom-0', 'Identificarme')
        ->assertDontSee('Entrada')
        ->assertDontSee('Salida')
        ->assertDontSee('Salir a comer')
        ->assertDontSee('Regresar de comer')
        ->assertDontSee('Vea sus marcas y sus horas')
        ->assertDontSee('Sobre su ubicación')
        ->assertDontSee('¿Puedo marcar sin internet?')
        ->assertDontSee('Si su centro tiene una pantalla QR')
        ->assertNotPresent('nav[aria-label="Secciones del portal"]')
        // No «Atrás» in the header (board 3): the way to the entrance is in «¿Aún no tiene su llave?».
        ->assertNotPresent('header a[href$="/me/acme"]')
        // The long text opens to read, whole (hallazgo 16).
        ->click('summary:has-text("¿Aún no tiene su llave?")')
        ->assertSee('Si ya creó su llave en este dispositivo, use «Identificarme».')
        ->assertScript(smallTouchTargets(), ''), 1);
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('marks the entry inside the zone with the QR, and shows the day and the next step', function (bool $dark): void {
    $page = phoneAtThePunchScreen($dark);
    standingAt($page, 19.4327, -99.1332);

    accessible(accessible($page->press('button:has-text("Entrada")')
        ->waitForText('Entrada registrada')
        // How it was taken in words, in its day, without a measure (hallazgo 20).
        ->assertSee('Con QR y ubicación')
        ->assertDontSee('Evidencia')
        ->assertSee('Su día')
        ->assertSee('Su registro no se puede borrar')
        ->assertSee('Ver mi semana')
        // The big button is gone: the day is told, and the next step comes back with «Listo».
        ->assertDontSee('Marcar entrada')
        ->assertPresent('button:has-text("Listo")')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]')
        ->assertScript(smallTouchTargets(), ''), 1)
        ->press('Listo')
        ->assertSee('Está trabajando')
        ->assertSee('Salir a comer')
        ->assertSee('Marcar salida')
        ->assertDontSee('Regresar de comer')
        ->assertScript(smallTouchTargets(), ''), 1);

    $mark = AttendanceMark::query()->sole();
    expect($mark->method)->toBe(MarkMethod::QrAndGeofence)->and($mark->employee_id)->toBe($this->ana->id)->and($mark->zone_id)->not->toBeNull();
})->with(['light' => [false], 'dark' => [true]]);

it('shows each test while the mark is checked, so the person sees it pass', function (): void {
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4327, -99.1332);
    // The server answers slowly, as on a bad connection.
    $page->script('() => { const real = window.fetch; window.fetch = (url, init) => String(url).endsWith("/punch") ? new Promise((resolve) => setTimeout(() => resolve(real(url, init)), 2500)) : real(url, init); }');

    accessible($page->press('button:has-text("Entrada")')
        ->waitForText('Comprobando el código y la zona')
        ->assertSee('Verificando')
        ->assertSee('Leyendo su ubicación')
        ->assertSee('Confirme con su huella, su rostro o su PIN')
        ->assertNoJavaScriptErrors(), 1);

    // Position and fingerprint passed (the browser's reader is instant); the server's check is the one in course.
    $page->assertScript(eventually('() => document.querySelector("[aria-current=step]").textContent === "Comprobando el código y la zona: en curso"'), true)
        ->waitForText('Entrada registrada');
});

it('blocks the mark outside the zone and says what happened and what to do', function (): void {
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4336, -99.1332);

    accessible($page->press('button:has-text("Entrada")')
        ->waitForText('Está fuera de la zona')
        ->assertSee('Acérquese a su centro de trabajo')
        ->assertSee('pida a Recursos Humanos una corrección')
        ->assertSee('Intentar de nuevo')
        ->assertSee('Pedir una corrección')
        ->assertScript(smallTouchTargets(), '')
        ->assertNoJavaScriptErrors(), 1);

    expect(AttendanceMark::query()->count())->toBe(0);

    // «Intentar de nuevo» marks again, now from inside the zone.
    standingAt($page, 19.4327, -99.1332);
    $page->press('Intentar de nuevo')->waitForText('Entrada registrada');

    expect(AttendanceMark::query()->sole()->zone_id)->not->toBeNull();
});

it('asks for the location when the person does not allow it', function (): void {
    $page = phoneAtThePunchScreen();

    accessible($page->press('button:has-text("Entrada")')
        ->waitForText('No tenemos su ubicación')
        ->assertSee('Permita la ubicación para este sitio')
        ->assertDontSee('Puede marcar sin ubicación')
        ->press('Cómo activarla')
        ->assertSee('Abra los ajustes de su teléfono')
        ->assertScript(smallTouchTargets(), '')
        ->assertNoJavaScriptErrors(), 1);

    expect(AttendanceMark::query()->count())->toBe(0);
});

/**
 * Ana marks her entry on this phone; then the phone is handed to Bob, who links his own key on it and opens Marcar from
 * the QR. The page still remembers Ana (under 10 minutes).
 */
function bobOnAnasPhone(): AwaitableWebpage
{
    $bob = EmployeeFactory::new()->create(['tenant_id' => test()->tenant->id, 'work_center_id' => test()->plant->id, 'name' => 'Bob Ruiz']);
    $clearKeys = null;
    $enroll = accessLinkPath(test()->ana->id);
    $page = visitPage('worker-access/link', $enroll, mobile: true, reach: function (AwaitableWebpage $page) use (&$clearKeys): void {
        $clearKeys = withFingerprintReader($page);
    });
    linkThePhone($page, test()->ana->id);
    standingAt($page, 19.4327, -99.1332);
    openPath($page, '/me/acme/punch?q='.QrToken::issue(test()->tenant->id, test()->plant->id, CarbonImmutable::now()))
        ->waitForText(', Ana')
        ->press('button:has-text("Entrada")')
        ->waitForText('Entrada registrada')
        ->press('Listo')
        ->waitForText('Está trabajando')
        ->assertScript('() => document.querySelector("h1").textContent.endsWith(", Ana")', true);

    expect($clearKeys)->toBeInstanceOf(Closure::class);
    $clearKeys();
    linkThePhone(openPath($page, accessLinkPath($bob->id)), $bob->id);

    return openPath($page, '/me/acme/punch?q='.QrToken::issue(test()->tenant->id, test()->plant->id, CarbonImmutable::now()))
        ->assertScript('() => document.querySelector("h1").textContent.endsWith(", Ana")', true)
        ->assertDontSee('Su día');
}

it('shows Bob his own name and steps when he marks on the phone that remembers Ana, and never her day', function (): void {
    $page = bobOnAnasPhone();

    // Bob taps the step offered to Ana: rejected, the screen now speaks to him and offers his step, with a word on why.
    accessible($page->press('button:has-text("Salir a comer")')
        ->waitForText('Primero marque su entrada.')
        ->assertScript('() => document.querySelector("h1").textContent.endsWith(", Bob")', true)
        ->assertScript('() => /\\bAna\\b/.test(document.body.innerText)', false)
        ->assertSee('Marcar entrada')
        ->press('button:has-text("Marcar entrada")')
        ->waitForText('Entrada registrada')
        ->assertScript('() => /\\bAna\\b/.test(document.body.innerText)', false)
        ->press('Listo')
        ->waitForText('Está trabajando')
        ->assertScript('() => document.querySelector("h1").textContent.endsWith(", Bob")', true)
        ->assertSee('Salir a comer')
        ->assertNoJavaScriptErrors(), 1);

    // Asked for his position: the on-site mark needs it, and it is inside the zone.
    expect(AttendanceMark::query()->where('employee_id', '!=', $this->ana->id)->sole()->zone_id)->not->toBeNull();
});

it('marks twice in a row without reloading: the first mark opens the session with a new id and a new CSRF token, and the second goes through', function (): void {
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4327, -99.1332);
    $page->script('() => { window.samePage = true; }');

    $page->press('button:has-text("Entrada")')
        ->waitForText('Entrada registrada')
        ->press('Listo')
        ->waitForText('Está trabajando')
        ->press('button:has-text("Salir a comer")')
        ->waitForText('Salida a comer registrada')
        ->assertScript('() => window.samePage === true', true)
        ->assertNoJavaScriptErrors();

    expect(AttendanceMark::query()->where('employee_id', $this->ana->id)->pluck('type')->all())->toBe([MarkType::Start, MarkType::BreakStart]);
});

it('says which day the correction asked from Marcar is about', function (): void {
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4336, -99.1332);

    $page->press('button:has-text("Entrada")')
        ->waitForText('Está fuera de la zona')
        ->press('Pedir una corrección')
        // «Corregir el jueves 12»: the day of the mark refused, in the company's time.
        ->waitForText('¿Qué marca le faltó?')
        ->assertScript('() => /Corregir el [a-záéíóúñ]+ \\d{1,2}/.test(document.body.innerText)', true)
        ->assertNoJavaScriptErrors();
});

it('forgets Ana at once when Bob says it is not him («¿No es usted?»)', function (): void {
    $page = bobOnAnasPhone();

    $page->press('No soy Ana')
        ->waitForText('Marcar su jornada')
        ->assertScript('() => /\\bAna\\b/.test(document.body.innerText)', false)
        ->assertSee('¿Aún no tiene su llave?')
        ->press('Identificarme')
        ->waitForText(', Bob')
        ->press('button:has-text("Marcar entrada")')
        ->waitForText('Entrada registrada')
        ->press('Listo')
        ->waitForText('Está trabajando')
        ->assertScript('() => document.querySelector("h1").textContent.endsWith(", Bob")', true)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('remembers in the browser that a mark was accepted, only then: that is when the start may offer the notices', function (): void {
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4327, -99.1332);
    $page->assertScript("() => localStorage.getItem('humetria-push-marked')", null);

    $page->press('button:has-text("Entrada")')->waitForText('Entrada registrada');

    $page->assertScript("() => localStorage.getItem('humetria-push-marked')", '1');
});

it('does not remember a mark that was refused', function (): void {
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4336, -99.1332);

    $page->press('button:has-text("Entrada")')->waitForText('Está fuera de la zona');

    $page->assertScript("() => localStorage.getItem('humetria-push-marked')", null);
});

it('gives the phone\'s notices up with «¿No es usted?»: the server forgets it and the browser drops it', function (): void {
    PushSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'endpoint' => 'https://fcm.googleapis.com/fcm/send/ana-phone']);
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4327, -99.1332);
    $page->press('button:has-text("Entrada")')->waitForText('Entrada registrada')->press('Listo')->waitForText('Está trabajando');
    // The worker's registration is a double (a real push manager does not exist in the test): this phone is subscribed as Ana's.
    $page->script(<<<'JS'
        () => {
            const endpoint = 'https://fcm.googleapis.com/fcm/send/ana-phone';
            const subscription = { endpoint, options: { applicationServerKey: null }, unsubscribe: () => { window.unsubscribed = true; return Promise.resolve(true); } };
            navigator.serviceWorker.getRegistration = () => Promise.resolve({ pushManager: { getSubscription: () => Promise.resolve(subscription) } });
        }
        JS);

    $page->press('No soy Ana')->waitForText('Marcar su jornada');

    $page->assertScript('() => window.unsubscribed === true', true);
    expect(PushSubscription::query()->count())->toBe(0);
});

it('keeps the steps compact at the foot of a phone, so the content is seen first (hallazgo 16)', function (): void {
    visitPage('attendance/punch', '/me/acme/punch', mobile: true)
        // The bar of actions took 353 px of 844; the board's takes about 190.
        ->assertScript('() => document.querySelector(".sticky.bottom-0").getBoundingClientRect().height <= 200', true)
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true);
});

it('tells a person who scanned the screen how long the scan serves (hallazgo 27)', function (): void {
    phoneAtThePunchScreen()
        ->assertScript('() => /Escaneó a las \\d{2}:\\d{2}, tiene 3 minutos para marcar\\./.test(document.body.innerText)', true);
});

it('asks a remote person for no code nor zone, and not for the position (hallazgo 38)', function (bool $dark): void {
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_mode' => WorkMode::Remote]);
    $enroll = accessLinkPath($this->ana->id);
    $page = visitPage('worker-access/link', $enroll, $dark, mobile: true, reach: fn (AwaitableWebpage $page) => withFingerprintReader($page));
    linkThePhone($page, $this->ana->id);

    // From her portal: the page knows how she marks before she signs. She never lets the page read her position.
    accessible(openPath($page, '/me/acme/punch')
        ->waitForText(', Ana')
        ->assertSee('Marque desde donde esté: no se le pedirá un QR ni estar en una zona.')
        ->assertDontSee('Sobre su ubicación')
        ->assertDontSee('Si su centro tiene una pantalla QR'), 1)
        ->press('button:has-text("Entrada")')
        ->waitForText('Entrada registrada')
        ->assertSee('Con su llave')
        ->assertNoJavaScriptErrors();

    expect(AttendanceMark::query()->sole())->method->toBe(MarkMethod::Remote)->latitude->toBeNull();
})->with(['light' => [false], 'dark' => [true]]);

/** Counts on the page every signature it asks for: each one starts with its options. */
function countSignatures(): string
{
    return '() => { window.signatures = 0; const real = window.fetch; window.fetch = (url, init) => { if (String(url).endsWith("/options")) { window.signatures++; } return real(url, init); }; }';
}

it('the agreement is signed apart, with a stroke and the key, once the person identified and before the step that proceeds is marked', function (): void {
    $enroll = accessLinkPath($this->ana->id);
    $page = visitPage('worker-access/link', $enroll, mobile: true, reach: fn (AwaitableWebpage $page) => withFingerprintReader($page));
    // Linked, without the agreement accepted.
    $page->press('button:has-text("Continuar")')->waitForText('cree su llave de acceso')->press('button:has-text("Crear llave")')->waitForText('Pendientes');
    standingAt($page, 19.4327, -99.1332);
    openPath($page, '/me/acme/punch?q='.QrToken::issue($this->tenant->id, $this->plant->id, CarbonImmutable::now()))
        ->waitForText(', Ana')
        ->press('No soy Ana')
        ->waitForText('Identificarme')
        ->script(countSignatures());

    // Identified, the person of the session reads and signs the agreement before any step (spec 4).
    accessible($page->press('Identificarme')
        ->waitForText('Falta firmar su acuerdo')
        ->press('Leer y firmar mi acuerdo')
        ->waitForText('Antes de marcar, firme el acuerdo')
        ->assertSee('Acuerdo de registro · versión 1')
        ->assertSee('Valor de prueba')
        ->assertSee('En una marca hecha sin conexión, la hora que usted indica se acota')
        ->assertDontSee('La hora la pone el servidor, no su teléfono')
        // The person reads all of what the acta keeps, the line it adds included.
        ->assertSee('Firmo que leí este acuerdo y que lo acepto.')
        ->assertSee('Lea el acuerdo')
        ->assertSee('Ahora no')
        ->assertButtonDisabled('Firmar el acuerdo')
        ->assertScript(smallTouchTargets(), ''), 1);
    $pad = $page->page()->locator('canvas[aria-label="Recuadro para trazar la firma"]');
    $pad->dragTo($pad, ['sourcePosition' => ['x' => 40, 'y' => 40], 'targetPosition' => ['x' => 260, 'y' => 110]]);
    $page->press('Firmar el acuerdo')
        ->waitForText('Listo: su firma del acuerdo quedó registrada en su acta. Ya puede marcar.')
        ->press('button:has-text("Marcar entrada")')
        ->waitForText('Entrada registrada')
        // Identifying, the agreement and the mark: each its own signature.
        ->assertScript('() => window.signatures', 3)
        ->assertNoJavaScriptErrors();

    $acta = Signature::query()->sole();
    expect(AgreementAcceptance::query()->where('employee_id', $this->ana->id)->sole()->signature_id)->toBe($acta->id)
        ->and($acta->kind)->toBe('attendance.agreement')->and($acta->stroke)->not->toBeNull()
        ->and(AttendanceMark::query()->sole()->type)->toBe(MarkType::Start);
});

it('opens on the agreement for the person of the session who has not signed it, before any step, and then marks', function (bool $dark): void {
    $enroll = accessLinkPath($this->ana->id);
    $page = visitPage('worker-access/link', $enroll, $dark, mobile: true, reach: fn (AwaitableWebpage $page) => withFingerprintReader($page));
    // Linked with her key, without the agreement accepted.
    $page->press('button:has-text("Continuar")')->waitForText('cree su llave de acceso')->press('button:has-text("Crear llave")')->waitForText('Pendientes');
    standingAt($page, 19.4327, -99.1332);

    accessible(openPath($page, '/me/acme/punch?q='.QrToken::issue($this->tenant->id, $this->plant->id, CarbonImmutable::now()))
        ->waitForText('Falta firmar su acuerdo')
        ->press('Leer y firmar mi acuerdo')
        ->waitForText('Antes de marcar, firme el acuerdo')
        ->assertSee(', Ana')
        ->assertSee('No soy Ana')
        ->assertSee('Firmo que leí este acuerdo y que lo acepto.')
        ->assertDontSee('Marcar entrada')
        ->assertDontSee('Salir a comer')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]')
        ->assertScript(smallTouchTargets(), ''), 1)
        ->script(countSignatures());
    $pad = $page->page()->locator('canvas[aria-label="Recuadro para trazar la firma"]');
    $pad->dragTo($pad, ['sourcePosition' => ['x' => 40, 'y' => 40], 'targetPosition' => ['x' => 260, 'y' => 110]]);
    $page->press('Firmar el acuerdo')
        ->waitForText('Listo: su firma del acuerdo quedó registrada en su acta. Ya puede marcar.')
        ->press('button:has-text("Marcar entrada")')
        ->waitForText('Entrada registrada')
        // The agreement and the mark: no refused mark before them.
        ->assertScript('() => window.signatures', 2)
        ->assertNoJavaScriptErrors();

    expect(AgreementAcceptance::query()->where('employee_id', $this->ana->id)->sole()->signature_id)->toBe(Signature::query()->sole()->id)
        ->and(AttendanceMark::query()->sole()->type)->toBe(MarkType::Start);
})->with(['light' => [false], 'dark' => [true]]);

it('spends no signature on a step that does not proceed: «Intentar de nuevo» says which goes first', function (): void {
    $page = bobOnAnasPhone();
    standingAt($page, 19.4336, -99.1332);

    // The phone greets Ana: Bob taps her step, which does not proceed for him.
    $page->press('button:has-text("Salir a comer")')
        ->waitForText('Está fuera de la zona')
        ->script(countSignatures());

    $page->press('Intentar de nuevo')
        ->waitForText('Primero marque su entrada.')
        ->assertSee('Marcar entrada')
        ->assertScript('() => window.signatures', 0);
});

it('tells an expired code apart and opens Marcar again without it, to scan the one on screen (hallazgo 26)', function (): void {
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4327, -99.1332);
    $this->travel(5)->minutes();

    accessible($page->press('button:has-text("Entrada")')
        ->waitForText('Ese código ya venció')
        ->assertSee('Escanee de nuevo'), 1)
        ->press('Escanee de nuevo')
        // The page that remembers her for a few minutes, now without the old code: it says how to scan the new one.
        ->waitForText('Al marcar, primero lea el código de la pantalla de su centro')
        ->assertScript('() => window.location.search', '')
        ->assertScript('() => document.querySelector("h1").textContent.endsWith(", Ana")', true);
});

/** Whether the steps at the foot sit fully above the portal's bar, none of them under it. */
function stepsAboveTheBar(): string
{
    return <<<'JS'
        () => {
            const bar = document.querySelector('[data-slot="worker-tab-bar"]').getBoundingClientRect();
            const steps = [...document.querySelectorAll('[aria-label="Su jornada"] button')];

            return steps.length > 0 && steps.every((step) => step.getBoundingClientRect().bottom <= bar.top);
        }
        JS;
}

it('is the Inicio of the person of the session: the bar, what waits for them and the steps above the bar, with no «Atrás»', function (bool $dark): void {
    App\Modules\Attendance\Models\WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-30']);

    accessible(phoneAtThePunchScreen($dark)
        ->assertSeeIn('nav[aria-label="Secciones del portal"] [aria-current="page"]', 'Inicio')
        ->assertSeeIn('nav[aria-label="Secciones del portal"]', 'Mi semana')
        ->assertSee('Lo que le espera')
        ->assertSee('Confirme su semana')
        ->assertNotPresent('header a[href$="/me/acme"]')
        ->assertScript(stepsAboveTheBar(), true)
        ->assertScript(spilledOut(), '')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]'), 1);
})->with(['light' => [false], 'dark' => [true]]);

it('lists no «Marcar» while nothing waits for the person: not on Marcar, its Inicio, nor in Pendientes, up to date', function (): void {
    // phoneAtThePunchScreen() signs the agreement with the key: nothing waits for Ana.
    $page = phoneAtThePunchScreen()->assertDontSee('Su entrada y su salida');

    $page->click('nav[aria-label="Secciones del portal"] a[href$="/me/acme/pending"]')->waitForText('Está al día')
        ->assertDontSee('Su entrada y su salida')
        ->assertNoJavaScriptErrors();
});

it('gives a phone that knows nobody no bar and nothing of anyone, and «Atrás» to the entrance', function (): void {
    visitPage('attendance/punch', '/me/acme/punch', mobile: true)
        ->assertNotPresent('nav[aria-label="Secciones del portal"]')
        ->assertDontSee('Lo que le espera')
        ->assertNotPresent('header a[href$="/me/acme"]')
        ->click('summary:has-text("¿Aún no tiene su llave?")')
        ->assertPresent('main a[href$="/me/acme"]');
});

it('takes a person who entered with RH\'s link and has no key yet to create one in two taps: Cuenta, then the key', function (): void {
    $page = visitPage('worker-access/key', accessLinkPath($this->ana->id), mobile: true, reach: fn (AwaitableWebpage $page) => $page->press('Continuar')->waitForText('cree su llave de acceso'));
    openPath($page, '/me/acme/punch')->waitForText(', Ana');

    $page->click('nav[aria-label="Secciones del portal"] a[href$="/me/acme/account"]')->waitForText('Su cuenta')
        ->click('Crear una llave aquí')->waitForText('cree su llave de acceso')
        ->assertPathIs('/me/acme/key');
});

it('closes the Inicio of the person of the session with how to install the app, and shows it to nobody else', function (): void {
    $iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';
    // A phone that knows nobody yet is not offered the app.
    visit('/me/acme/punch')->on()->iPhone14Pro()->withUserAgent($iphone)->assertNoJavaScriptErrors()->assertSee('Marcar su jornada')
        ->assertDontSee('Instale la app de Acme');
    App\Modules\WorkerAccess\Models\WorkerAccessLink::factory()->withToken('install-token')->requested()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $page = visit('/me/acme/link/install-token')->on()->iPhone14Pro()->withUserAgent($iphone)->assertNoJavaScriptErrors();
    $page->press('Continuar')->waitForText('Pendientes');

    accessible(openPath($page, '/me/acme/punch')->waitForText(', Ana')
        ->assertSee('Instale la app de Acme')
        ->assertSee('El ícono abre Marcar.')
        ->assertScript('() => [...document.querySelectorAll("main section")].at(-1).textContent.includes("Instale la app")', true), 1);

});

/** Ana at work for an hour, of a schedule of 8 every day: more than 60 minutes are left. */
function anaAnHourIn(): void
{
    AttendanceSchedule::factory()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'minutes_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 480, 7 => 480]]);
    AttendanceMark::factory()->create(['tenant_id' => test()->tenant->id, 'work_center_id' => test()->plant->id, 'employee_id' => test()->ana->id, 'type' => MarkType::Start, 'marked_at' => CarbonImmutable::now()->subHour()]);
}

it('asks before an early end, and «No, volver» marks nothing; confirming marks with the one verification', function (bool $dark): void {
    anaAnHourIn();
    $page = phoneAtThePunchScreen($dark);
    standingAt($page, 19.4327, -99.1332);
    $page->script(countSignatures());

    // The meal first while more than an hour is left; the end, smaller, asks.
    accessible($page->assertSee('Salir a comer')
        ->press('button:has-text("Marcar salida")')
        ->waitForText('¿Terminar su jornada?')
        ->assertSee('Lleva 1 h de 8 h.')
        ->assertSee('No, volver')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]'), 1)
        ->click('[data-bottom-sheet] button:has-text("No, volver")')
        ->assertDontSee('¿Terminar su jornada?')
        ->assertScript('() => window.signatures', 0);
    expect(AttendanceMark::query()->count())->toBe(1);

    $page->press('button:has-text("Marcar salida")')
        ->waitForText('¿Terminar su jornada?')
        ->click('[data-bottom-sheet] button:has-text("Sí, marcar salida")')
        ->waitForText('Salida registrada')
        ->assertScript('() => window.signatures', 1);
    expect(AttendanceMark::query()->latest('marked_at')->firstOrFail()->type)->toBe(MarkType::End);
})->with(['light' => [false], 'dark' => [true]]);

it('keeps each amount of hours whole in «¿Terminar su jornada?» on a 375 px phone: «h.» never alone on its line', function (int $minutes, string $lleva, bool $atMeal): void {
    AttendanceSchedule::factory()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'minutes_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 480, 7 => 480]]);
    // At her meal for ten minutes, the time worked stops at its start.
    $marks = $atMeal ? [[MarkType::Start, $minutes + 10], [MarkType::BreakStart, 10]] : [[MarkType::Start, $minutes]];
    foreach ($marks as [$type, $ago]) {
        AttendanceMark::factory()->create(['tenant_id' => test()->tenant->id, 'work_center_id' => test()->plant->id, 'employee_id' => test()->ana->id, 'type' => $type, 'marked_at' => CarbonImmutable::now()->subMinutes($ago)]);
    }
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4327, -99.1332);

    $page->press($atMeal ? 'button:has-text("Terminar mi jornada")' : 'button:has-text("Marcar salida")')
        ->waitForText('¿Terminar su jornada?')
        ->assertScript('() => window.innerWidth', 375)
        ->assertSee($atMeal ? "lleva {$lleva} de 8 h." : "Lleva {$lleva} de 8 h.")
        ->assertScript(brokenRuns('[data-bottom-sheet] p', '\\d+ h( \\d+ min)?\\.?|\\d+ min\\.?'), '')
        ->assertNoJavaScriptErrors();
})->with([
    'working, 1 h' => [60, '1 h', false],
    'working, 3 h 10 min' => [190, '3 h 10 min', false],
    'at the meal, 4 h 58 min' => [298, '4 h 58 min', true],
    'at the meal, 3 h' => [180, '3 h', true],
    'at the meal, 45 min' => [45, '45 min', true],
]);

it('leaves «No se registró ninguna marca» when the person does not confirm it is them', function (): void {
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4327, -99.1332);
    $page->script('() => { navigator.credentials.get = () => Promise.reject(new DOMException("closed", "NotAllowedError")); }');

    accessible($page->press('button:has-text("Entrada")')
        ->waitForText('No se registró ninguna marca')
        ->assertSee('Canceló la verificación'), 1);
    expect(AttendanceMark::query()->count())->toBe(0);
});

it('asks the server again for the step when the app comes back to the front', function (): void {
    $page = phoneAtThePunchScreen();
    $page->assertSee('Marcar entrada');
    // Marked elsewhere meanwhile (the kiosk of the center).
    AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'employee_id' => $this->ana->id, 'type' => MarkType::Start, 'marked_at' => CarbonImmutable::now()]);

    $page->script('() => document.dispatchEvent(new Event("visibilitychange"))');
    $page->waitForText('Salir a comer')->assertSee('Está trabajando')->assertDontSee('Marcar entrada');
});

/** Ana's day, closed with its end an hour ago: a start now is a return (criterio 5.2). */
function anaDayEnded(): void
{
    foreach ([[MarkType::Start, 3], [MarkType::End, 1]] as [$type, $hours]) {
        AttendanceMark::factory()->create(['tenant_id' => test()->tenant->id, 'work_center_id' => test()->plant->id, 'employee_id' => test()->ana->id, 'type' => $type, 'marked_at' => CarbonImmutable::now()->subHours($hours)]);
    }
}

it('asks why the person came back before marking a return, and «Cancelar» marks nothing', function (bool $dark): void {
    anaDayEnded();
    $page = phoneAtThePunchScreen($dark);
    standingAt($page, 19.4327, -99.1332);
    $page->script(countSignatures());

    accessible($page->press('button:has-text("Regresé a trabajar")')
        ->waitForText('¿Regresó a trabajar hoy?')
        ->assertSee('Lo ve Recursos Humanos.')
        ->assertButtonDisabled('Marcar mi regreso')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]'), 1)
        ->click('button:has-text("Cancelar")')
        ->assertDontSee('¿Regresó a trabajar hoy?')
        ->assertScript('() => window.signatures', 0);
    expect(AttendanceMark::query()->count())->toBe(2);

    $page->press('button:has-text("Regresé a trabajar")')
        ->waitForText('¿Regresó a trabajar hoy?')
        ->type('#return-reason', 'Volví a cerrar el inventario.')
        ->click('button:has-text("Marcar mi regreso")')
        ->waitForText('Entrada registrada')
        ->assertScript('() => window.signatures', 1);
    expect(AttendanceMark::query()->latest('marked_at')->firstOrFail())->type->toBe(MarkType::Start)
        ->return_reason->toBe('Volví a cerrar el inventario.')->method->toBe(MarkMethod::QrAndGeofence);
})->with(['light' => [false], 'dark' => [true]]);

it('opens the form of the return when the server says a start is one, from any step, and keeps the code read', function (): void {
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4327, -99.1332);

    // The page opened before her day ended at the tablet: the person taps the entry, which the server says is a return.
    anaDayEnded();
    $page->press('button:has-text("Marcar entrada")')
        ->waitForText('¿Regresó a trabajar hoy?')
        ->assertDontSee('No se pudo marcar')
        ->type('#return-reason', 'Me llamaron por una entrega.')
        ->click('button:has-text("Marcar mi regreso")')
        ->waitForText('Entrada registrada')
        ->assertNoJavaScriptErrors();

    // The code the page opened with went with the mark again.
    expect(AttendanceMark::query()->latest('marked_at')->firstOrFail())->return_reason->toBe('Me llamaron por una entrega.')
        ->method->toBe(MarkMethod::QrAndGeofence);
});

it('tries a return again with its reason: «Intentar de nuevo» asks no second verification for it', function (): void {
    anaDayEnded();
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4336, -99.1332);
    $page->script(countSignatures());

    $page->press('button:has-text("Regresé a trabajar")')
        ->waitForText('¿Regresó a trabajar hoy?')
        ->type('#return-reason', 'Volví a cerrar el inventario.')
        ->click('button:has-text("Marcar mi regreso")')
        ->waitForText('Está fuera de la zona');

    standingAt($page, 19.4327, -99.1332);
    $page->press('Intentar de nuevo')
        ->waitForText('Entrada registrada')
        ->assertScript('() => window.signatures', 2);
    expect(AttendanceMark::query()->latest('marked_at')->firstOrFail()->return_reason)->toBe('Volví a cerrar el inventario.');
});

it('reads the code again for a return when the one in hand was read in the app: writing the reason never lets it expire', function (): void {
    $page = visitPage('worker-access/link', accessLinkPath($this->ana->id), mobile: true, reach: fn (AwaitableWebpage $page) => withFingerprintReader($page));
    linkThePhone($page, $this->ana->id);
    standingAt($page, 19.4327, -99.1332);
    // Marcar opened without the code in its address: the only code there is, is the one the camera reads.
    openPath($page, '/me/acme/punch')->waitForText(', Ana');
    withCameraShowing($page, originOf($page).'/me/acme/punch?q='.QrToken::issue($this->tenant->id, $this->plant->id, CarbonImmutable::now()));

    // The page opened before her day ended at the tablet: the entry reads the code in the app, and the server says it is a return.
    anaDayEnded();
    $page->press('button:has-text("Marcar entrada")')
        ->waitForText('¿Regresó a trabajar hoy?');

    // Two minutes writing: the code read before no longer counts; the screen shows a new one.
    $this->travel(2)->minutes();
    withCameraShowing($page, originOf($page).'/me/acme/punch?q='.QrToken::issue($this->tenant->id, $this->plant->id, CarbonImmutable::now()));
    $page->type('#return-reason', 'Volví a cerrar el inventario.')
        ->click('button:has-text("Marcar mi regreso")')
        ->waitForText('Entrada registrada')
        ->assertNoJavaScriptErrors();

    expect(AttendanceMark::query()->latest('marked_at')->firstOrFail())->return_reason->toBe('Volví a cerrar el inventario.')
        ->method->toBe(MarkMethod::QrAndGeofence);
});

it('forgets the reason written with «¿No es usted?»: it never goes with the return of whoever marks next', function (): void {
    anaDayEnded();
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4327, -99.1332);
    $page->press('button:has-text("Regresé a trabajar")')
        ->waitForText('¿Regresó a trabajar hoy?')
        ->type('#return-reason', 'Volví a cerrar el inventario.');

    // Meanwhile her return was marked at the tablet: this one is refused for its order, and the reason stays written.
    $tablet = fn (MarkType $type, int $minutesAgo) => AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'employee_id' => $this->ana->id, 'type' => $type, 'marked_at' => CarbonImmutable::now()->subMinutes($minutesAgo)]);
    $tablet(MarkType::Start, 2);
    $page->click('button:has-text("Marcar mi regreso")')
        ->waitForText('Ya marcó su entrada.');
    // The tablet closes that return too: a start now is a return again.
    $tablet(MarkType::End, 1);

    $page->press('No soy Ana')
        ->waitForText('Identificarme')
        ->press('Identificarme')
        ->waitForText(', Ana')
        ->press('button:has-text("Regresé a trabajar")')
        ->waitForText('¿Regresó a trabajar hoy?')
        ->assertValue('#return-reason', '');
    expect(AttendanceMark::query()->count())->toBe(4);
});

it('identifies a phone that knows nobody and then marks, with the code its address carried', function (): void {
    $page = phoneAtThePunchScreen();
    standingAt($page, 19.4327, -99.1332);

    $page->press('No soy Ana')
        ->waitForText('Identificarme')
        ->assertDontSee('Marcar entrada')
        ->press('Identificarme')
        ->waitForText(', Ana')
        ->assertScript('() => new URLSearchParams(location.search).has("q")', true)
        ->press('button:has-text("Marcar entrada")')
        ->waitForText('Entrada registrada')
        ->assertNoJavaScriptErrors();

    // The code of the screen went with the mark: Marcar came back at its own address, not where the entrance sends.
    expect(AttendanceMark::query()->sole()->method)->toBe(MarkMethod::QrAndGeofence);
});

it('identifies a new phone, one never linked, that carries a key of the person, and then marks (spec 4)', function (): void {
    $reader = null;
    $page = visitPage('worker-access/link', accessLinkPath($this->ana->id), mobile: true, reach: function (AwaitableWebpage $page) use (&$reader): void {
        $reader = fingerprintReader($page);
    });
    linkThePhone($page, $this->ana->id);
    expect($reader)->toBeArray();

    $phone = newPhoneWithKeysOf($reader, '/me/acme/punch?q='.QrToken::issue($this->tenant->id, $this->plant->id, CarbonImmutable::now()));
    standingAt($phone, 19.4327, -99.1332);
    $phone->assertSee('Identificarme')
        ->assertDontSee('No soy Ana')
        ->assertScript('() => /\\bAna\\b/.test(document.body.innerText)', false)
        ->press('Identificarme')
        ->waitForText(', Ana')
        ->press('button:has-text("Marcar entrada")')
        ->waitForText('Entrada registrada')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(AttendanceMark::query()->sole()->method)->toBe(MarkMethod::QrAndGeofence);
});

it('leaves «Identificarme» usable again when Marcar does not come back after the key served (the visit fails)', function (): void {
    $page = phoneAtThePunchScreen();
    $page->press('No soy Ana')
        ->waitForText('Identificarme')
        // The visit back to Marcar is cut off once the key served: as a network lost on the way.
        ->script('() => { const open = XMLHttpRequest.prototype.open; const send = XMLHttpRequest.prototype.send; XMLHttpRequest.prototype.open = function (method, url, ...rest) { this.toPunch = method.toUpperCase() === "GET" && String(url).includes("/me/acme/punch"); return open.call(this, method, url, ...rest); }; XMLHttpRequest.prototype.send = function (body) { send.call(this, body); if (this.toPunch) { window.cutOff = true; this.abort(); } }; }');

    $page->press('Identificarme')
        ->assertScript('() => new Promise((resolve) => { const check = setInterval(() => { const button = [...document.querySelectorAll("button")].find((b) => b.textContent.includes("Identificarme")); if (window.cutOff === true && button !== undefined && !button.disabled) { clearInterval(check); resolve(true); } }, 50); })', true)
        ->assertNoJavaScriptErrors();
});

it('says a key that does not serve to identify, and leaves the way to ask for a link', function (): void {
    $page = phoneAtThePunchScreen();
    $page->press('No soy Ana')->waitForText('Identificarme');
    App\Modules\WorkerAccess\Models\WorkerCredential::query()->withoutGlobalScopes()->update(['revoked_at' => CarbonImmutable::now()]);

    accessible($page->press('Identificarme')
        ->waitForText('No reconocimos esa llave. Intente de nuevo o pida un enlace por correo.')
        ->assertSee('Identificarme')
        ->assertDontSee('Marcar entrada')
        ->click('summary:has-text("¿Aún no tiene su llave?")')
        ->assertPresent('main a[href$="/me/acme"]')
        ->assertNoJavaScriptErrors(), 1);
});

it('tells the person of the session Marcar cannot greet (a hire not yet placed) that they cannot mark yet, with their bar and nothing to identify', function (): void {
    $hire = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'gender' => null, 'area_id' => null]);
    App\Modules\WorkerAccess\Models\WorkerAccessLink::factory()->withToken('hire-token')->requested()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $hire->id]);
    $page = visit('/me/acme/link/hire-token')->on()->mobile()->assertNoJavaScriptErrors();
    $page->press('Continuar')->waitForText('Pendientes');

    accessible(openPath($page, '/me/acme/punch')->waitForText('Todavía no puede marcar. Pregunte a Recursos Humanos.')
        ->assertPresent('nav[aria-label="Secciones del portal"]')
        ->assertDontSee('Identificarme')
        ->assertDontSee('Marcar entrada')
        ->assertDontSee('Vea sus marcas y sus horas')
        ->assertDontSee('Sobre su ubicación')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]'), 1);
});

it('draws the icon of the day in the company\'s accent, as the canvas does, working and with the day done', function (array $marks): void {
    $this->tenant->forceFill(['brand_color' => '#7c2d12'])->save();
    foreach ($marks as [$type, $hours]) {
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'employee_id' => $this->ana->id, 'type' => $type, 'marked_at' => CarbonImmutable::now()->subHours($hours)]);
    }

    phoneAtThePunchScreen()
        ->assertScript(<<<'JS'
            () => {
                const tile = document.querySelector('[aria-label="Su jornada"] [data-slot="tone-tile"]');
                const accent = getComputedStyle(document.documentElement).getPropertyValue('--primary').trim();
                const probe = document.createElement('span');
                probe.style.color = 'var(--primary)';
                document.body.append(probe);
                const primary = getComputedStyle(probe).color;
                probe.remove();

                return accent !== '' && getComputedStyle(tile).color === primary;
            }
            JS, true);
})->with([
    'working' => [[[MarkType::Start, 1]]],
    'done' => [[[MarkType::Start, 3], [MarkType::End, 1]]],
]);
