<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\IssueKioskDevice;
use App\Modules\Attendance\Actions\RevokeKioskDevice;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Pest\Browser\Api\AwaitableWebpage;

/*
 * The center's tablet with a badge and a PIN (criterios 4.2, 5.1, 5.2 and 5.5; board «Sin teléfono»): on a screen RH allowed to
 * take marks, a person without a phone reads or types their badge, types their PIN on the screen's own keypad, chooses it the
 * first time and is sent to sign the agreement, marks, and sees, confirms or disputes their week. Nothing of the person before the PIN,
 * nothing kept after: every step clears back to the QR.
 */
const TABLET_BADGE = 'K7M2Q9XR4T8P';
const TABLET_PIN = '482913';

beforeEach(function (): void {
    // Wednesday 11 November 2026, 08:00 in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 14:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
});

/** The link that opens the QR screen of «Planta Norte», allowed (or not) to take marks with a badge. */
function tabletLink(WorkCenter $center, bool $mayPunch = true): string
{
    $token = resolve(IssueKioskDevice::class)->handle($center->id, 'Entrada principal', $mayPunch);

    return route('attendance.device.kiosk.activate', [$center->tenant()->firstOrFail()->slug, $token], absolute: false);
}

/** Ana's badge, with her PIN chosen and the agreement accepted unless said otherwise. */
function anasBadge(object $test, bool $pin = true, bool $accepted = true): void
{
    if ($accepted) {
        agreementAccepted($test->ana->id);
    }

    $badge = WorkerBadge::factory()->withCode(TABLET_BADGE);
    ($pin ? $badge->withPin(TABLET_PIN) : $badge)->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id]);
}

/** From the QR at rest to the PIN: «No tengo teléfono», then the badge typed (a headless browser has no camera). */
function toPin(AwaitableWebpage $page, string $badge = 'k7m2-q9xr-4t8p'): AwaitableWebpage
{
    return $page->press('button:has-text("No tengo teléfono")')
        ->waitForText('Escriba el número de su gafete')
        ->assertDontSee('Ana López')
        ->type('#kiosk-badge', $badge)
        ->click('Continuar')
        ->waitForText('Escriba su PIN')
        ->assertDontSee('Ana López');
}

/** Six numbers on the screen's keypad, never on the tablet's keyboard. */
function onKeypad(AwaitableWebpage $page, string $pin): AwaitableWebpage
{
    $keys = json_encode(str_split($pin), JSON_THROW_ON_ERROR);

    $page->script("() => { for (const key of {$keys}) { [...document.querySelectorAll('[data-pin-pad] button')].find((button) => button.textContent.trim() === key).click(); } }");

    return $page;
}

/** Nothing of the person stays: nothing stored but the theme, the same address, no new entry in the history. */
function forgetsEverybody(AwaitableWebpage $page, int $history): void
{
    $page->assertScript('() => [...Object.keys(localStorage), ...Object.keys(sessionStorage)].join()', 'appearance')
        ->assertScript('() => window.location.pathname', '/a/acme/kiosk')
        ->assertScript('() => window.location.search', '')
        ->assertScript('() => history.length', $history);
}

it('offers «No tengo teléfono» only on a screen RH allowed to take marks', function (bool $dark, bool $mobile): void {
    accessible(visitPage('attendance/kiosk', tabletLink($this->plant), $dark, $mobile)
        ->waitForText('Conectada')
        ->assertSee('¿No tiene teléfono o no le funciona?')
        ->assertSee('No tengo teléfono: marcar aquí'), 1);

    visitPage('attendance/kiosk', tabletLink($this->plant, mayPunch: false))
        ->waitForText('Conectada')
        ->assertDontSee('No tengo teléfono');
})->with([
    'light desktop' => [false, false],
    'dark mobile' => [true, true],
]);

it('still fits the whole code with the way in for whoever has no phone', function (int $width, int $height): void {
    $page = visitPage('attendance/kiosk', tabletLink($this->plant))->resize($width, $height)->waitForText('Conectada');

    $page->assertScript('() => document.documentElement.scrollHeight <= window.innerHeight', true)
        ->assertScript('() => { const box = document.querySelector("[data-kiosk-qr] img").getBoundingClientRect(); return box.width >= 400 && box.top >= 0 && box.bottom <= window.innerHeight; }', true);
})->with([
    'tablet' => [1280, 800],
    'laptop' => [1366, 768],
]);

it('shows the way in at rest, and the whole keypad with its buttons, without scrolling on a tablet', function (int $width, int $height): void {
    anasBadge($this);
    $page = resizeTo(visitPage('attendance/kiosk', tabletLink($this->plant)), $width, $height)->waitForText('Conectada');
    $inside = '(selector) => [...document.querySelectorAll(selector)].every((box) => { const rect = box.getBoundingClientRect(); return rect.top >= 0 && rect.bottom <= window.innerHeight && rect.left >= 0 && rect.right <= window.innerWidth; })';

    // On a tablet the way in is on the screen at rest; on a phone, under the steps.
    if ($width >= 768) {
        $page->assertScript("() => ({$inside})('main button')", true);
    }

    toPin($page);
    // Nothing wider than the screen; on a tablet, nothing to scroll either (a phone scrolls past the center's header).
    $page->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true);

    if ($width >= 768) {
        $page->assertScript("() => ({$inside})('[data-pin-pad] button, [data-pin-pad] [aria-hidden] > span')", true)
            ->assertScript('() => document.documentElement.scrollHeight <= window.innerHeight', true)
            ->assertScript('() => [...document.querySelectorAll("[data-pin-pad] button")].every((key) => key.getBoundingClientRect().height >= 64)', true);
    }
})->with([
    'landscape' => [1024, 768],
    'portrait' => [768, 1024],
    'narrowest phone' => [320, 700],
]);

it('rings the box the next number goes in, also when the keys are tapped and the field keeps its focus', function (): void {
    anasBadge($this);
    $page = toPin(visitPage('attendance/kiosk', tabletLink($this->plant))->waitForText('Conectada'));
    $ringed = '() => [...document.querySelectorAll("[data-pin-pad] [aria-hidden] > span")].map((box) => box.hasAttribute("data-active"))';

    $page->assertScript($ringed, [true, false, false, false, false, false]);
    onKeypad($page, '48');
    $page->assertScript($ringed, [false, false, true, false, false, false]);
    onKeypad($page, '2913');
    $page->waitForText('Buenos días, Ana López.');
});

it('keeps the ring of the box the next number goes in clear of the box beside it on the narrowest phone', function (): void {
    anasBadge($this);
    $page = toPin(resizeTo(visitPage('attendance/kiosk', tabletLink($this->plant), false, true), 320, 700)->waitForText('Conectada'));
    onKeypad($page, '4');

    // At least 4 px of air between the ring and the next box, and the six boxes inside the screen.
    $page->assertScript('() => ((scope) => { const active = [...document.querySelectorAll(scope)].find((box) => getComputedStyle(box).outlineStyle !== "none" && box.nextElementSibling !== null); const style = getComputedStyle(active); const reach = parseFloat(style.outlineOffset) + parseFloat(style.outlineWidth); return active.nextElementSibling.getBoundingClientRect().left - active.getBoundingClientRect().right - reach; })("[data-pin-pad] [aria-hidden] > span") >= 4', true)
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true);
});

it('marks with the badge and the PIN, names the person only after the PIN, and clears itself', function (bool $dark, bool $mobile): void {
    anasBadge($this);
    $page = visitPage('attendance/kiosk', tabletLink($this->plant), $dark, $mobile)->waitForText('Conectada');
    // The tablet lets the page read where it is: each mark carries it (criterio 3.4).
    standingAt($page, 19.4327, -99.1332);
    $history = $page->script('() => history.length');

    toPin($page);
    accessible($page, 1);
    // The PIN is never shown: a dot for each number.
    onKeypad($page, TABLET_PIN)
        ->waitForText('Buenos días, Ana López.')
        ->assertSee('Hoy aún no marca.')
        ->assertSee('Ver mi semana')
        ->assertSee('No soy yo')
        ->assertDontSee(TABLET_PIN);
    accessible($page, 1);

    $page->click('Marcar entrada')
        ->waitForText('Entrada registrada · 08:00')
        ->assertSee('Con su gafete y su PIN, en la tableta de este centro.')
        ->assertSee('La pantalla se limpia en');
    accessible($page, 1);

    // Five seconds later the QR again, and nothing of Ana.
    $page->waitForText('Escanee para marcar', 10)
        ->assertDontSee('Ana López')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
    forgetsEverybody($page, $history);

    expect(AttendanceMark::query()->where('employee_id', $this->ana->id)->sole())
        ->type->toBe(MarkType::Start)
        ->badge_id->not->toBeNull()
        ->kiosk_id->toBe(KioskDevice::query()->sole()->id)
        ->latitude->toBe('19.432700');
})->with([
    'tablet, light' => [false, false],
    'phone, dark' => [true, true],
]);

it('lets the person choose their PIN the first time, repeat it, and sign the agreement at «Documentos por firmar» before marking', function (bool $mobile): void {
    anasBadge($this, pin: false, accepted: false);
    $tablet = visitPage('attendance/kiosk', tabletLink($this->plant), mobile: $mobile)->waitForText('Conectada');
    standingAt($tablet, 19.4327, -99.1332);
    $page = toPin($tablet);

    $page->press('button:has-text("Es mi primera vez")')->waitForText('Elija su PIN');
    onKeypad($page, '135790')->waitForText('Repita su PIN');
    // Two that differ: said, and chosen again.
    onKeypad($page, '135791')->waitForText('Los dos PIN no son iguales');
    $page->click('Intentar de nuevo')->waitForText('Elija su PIN');
    onKeypad($page, '135790')->waitForText('Repita su PIN');
    onKeypad($page, '135790')
        ->waitForText('Antes de marcar, firme el acuerdo')
        ->assertSee('Acuerdo de registro · versión')
        ->assertSee('Firmo que leí este acuerdo y que lo acepto.');
    accessible($page, 1);

    // Signed apart, with its acta: the badge, the PIN and the stroke at «Documentos por firmar» of the same screen.
    $page->click('Firmar el acuerdo')->waitForText('Escriba su gafete')
        ->type('#tablet-badge', 'k7m2-q9xr-4t8p')->click('Continuar')->waitForText('Escriba su PIN');
    onKeypad($page, '135790')->waitForText('Documentos por firmar');
    $page->click('text="Acuerdo de registro de jornada, versión 1"')->waitForText('Lea el documento');
    $pad = $page->page()->locator('canvas[aria-label="Recuadro para trazar la firma"]');
    $pad->dragTo($pad, ['sourcePosition' => ['x' => 40, 'y' => 40], 'targetPosition' => ['x' => 260, 'y' => 110]]);
    $page->click('Firmar con mi PIN')->waitForText('Firme con su PIN');
    onKeypad($page, '135790')->waitForText('Firmado');
    $page->click('Terminar')->waitForText('Escanee para marcar');

    onKeypad(toPin($page), '135790')
        ->waitForText('Buenos días, Ana López.')
        ->click('Marcar entrada')
        ->waitForText('Entrada registrada · 08:00')
        ->assertNoJavaScriptErrors();
    expect(App\Modules\Attendance\Models\AgreementAcceptance::query()->sole()->signature_id)->not->toBeNull();
})->with([
    'tablet' => [false],
    'phone' => [true],
]);

it('takes no mark when the tablet cannot say where it is, and says why (Victor, 2026-12-10)', function (): void {
    anasBadge($this);
    $page = visitPage('attendance/kiosk', tabletLink($this->plant))->waitForText('Conectada');

    onKeypad(toPin($page), TABLET_PIN)
        ->waitForText('Buenos días, Ana López.')
        ->click('Marcar entrada')
        ->waitForText('Para marcar se necesita su ubicación', 20)
        ->assertNoJavaScriptErrors();

    expect(AttendanceMark::query()->count())->toBe(0);
});

it('says the same of a wrong PIN and of a badge nobody has, with a way out', function (): void {
    anasBadge($this);
    $page = visitPage('attendance/kiosk', tabletLink($this->plant))->waitForText('Conectada');

    onKeypad(toPin($page), '000000')
        ->waitForText('No reconocimos ese gafete con ese PIN')
        ->assertDontSee('Ana López');
    accessible($page, 1);
    $page->click('Salir')->waitForText('Escanee para marcar');

    onKeypad(toPin($page, 'ZZZZ-ZZZZ-ZZZZ'), TABLET_PIN)
        ->waitForText('No reconocimos ese gafete con ese PIN')
        ->click('Intentar de nuevo')
        ->waitForText('Escriba su PIN')
        ->assertNoJavaScriptErrors();
});

it('says it only marks with a connection, and what to do instead', function (): void {
    anasBadge($this);
    $page = toPin(visitPage('attendance/kiosk', tabletLink($this->plant))->waitForText('Conectada'));
    $page->script('() => { const real = window.fetch; window.fetch = (url, init) => String(url).includes("/kiosk/") ? Promise.reject(new TypeError("offline")) : real(url, init); }');

    onKeypad($page, TABLET_PIN)
        ->waitForText('Esta pantalla no tiene conexión')
        ->assertSee('hoja de contingencia')
        ->assertSee('corrección')
        ->assertNoJavaScriptErrors();
});

it('shows the page of a screen that no longer exists once RH revoked it', function (): void {
    anasBadge($this);
    $page = toPin(visitPage('attendance/kiosk', tabletLink($this->plant))->waitForText('Conectada'));
    resolve(RevokeKioskDevice::class)->handle(KioskDevice::query()->sole()->id);

    onKeypad($page, TABLET_PIN)
        ->waitForText('Error 404')
        ->assertDontSee('Ana López');
});

describe('the week', function (): void {
    beforeEach(function (): void {
        anasBadge($this);
        // Last week: Monday and Tuesday, 9:00 to 17:00; the rest of the week, rest days.
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'minutes_by_weekday' => [1 => 480, 2 => 480, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0]]);
        $monday = WeekPeriod::containing(CarbonImmutable::now()->subWeek(), 'America/Mexico_City')->start();
        foreach ([[MarkType::Start, 0, '09:00'], [MarkType::End, 0, '17:00'], [MarkType::Start, 1, '09:00'], [MarkType::End, 1, '17:00']] as [$type, $day, $time]) {
            AttendanceMark::factory()->create([
                'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id,
                'type' => $type, 'marked_at' => $monday->addDays($day)->setTimeFromTimeString($time)->utc(),
            ]);
        }
    });

    it('shows the last week over and confirms it with the badge and the PIN', function (bool $dark, bool $mobile): void {
        $page = visitPage('attendance/kiosk', tabletLink($this->plant), $dark, $mobile)->waitForText('Conectada');
        onKeypad(toPin($page), TABLET_PIN)->waitForText('Buenos días, Ana López.');

        $page->click('Ver mi semana')
            ->waitForText('Su semana')
            ->assertSee('Del 2 al 8 de noviembre de 2026')
            ->assertSee('Sin confirmar')
            ->assertSee('16 h');
        accessible($page, 1);

        $page->click('Confirmar mi semana')
            ->waitForText('Confirmada')
            ->assertNoJavaScriptErrors();

        // The week under way, too: nothing to answer yet.
        $page->click('Esta semana')
            ->waitForText('Podrá confirmarla u objetarla cuando termine el domingo.')
            ->assertDontSee('Confirmar mi semana');
    })->with([
        'tablet, light' => [false, false],
        'phone, dark' => [true, true],
    ]);

    it('disputes it with a reason, kept when the ticket died and sent after the badge and the PIN again', function (): void {
        config(['attendance.kiosk_badge.ticket_seconds' => 2]);
        $page = visitPage('attendance/kiosk', tabletLink($this->plant))->waitForText('Conectada');
        onKeypad(toPin($page), TABLET_PIN)->waitForText('Buenos días, Ana López.');

        $page->click('Ver mi semana')->waitForText('Su semana')
            ->click('No estoy de acuerdo')
            ->type('#kiosk-dispute', 'El martes salí a las 18:00, no a las 17:00.');
        // Longer than the ticket lives: the step asks for the badge and the PIN again and keeps the reason.
        $this->travel(3)->seconds();
        $page->click('Enviar mi objeción')
            ->waitForText('Pase su gafete y su PIN otra vez')
            ->assertSee('Lo que haya escrito se conserva.')
            ->assertDontSee('Ana López')
            ->type('#kiosk-badge', TABLET_BADGE)
            ->click('Continuar')
            ->waitForText('Escriba su PIN');
        onKeypad($page, TABLET_PIN)
            ->waitForText('Objetada')
            ->assertSee('El martes salí a las 18:00, no a las 17:00.')
            ->assertNoJavaScriptErrors();
    });

    it('asks for the badge and the PIN again when the ticket died, promising to keep nothing when nothing was written', function (): void {
        config(['attendance.kiosk_badge.ticket_seconds' => 2]);
        $page = visitPage('attendance/kiosk', tabletLink($this->plant))->waitForText('Conectada');
        onKeypad(toPin($page), TABLET_PIN)->waitForText('Buenos días, Ana López.');

        $this->travel(3)->seconds();
        $page->click('Ver mi semana')
            ->waitForText('Pase su gafete y su PIN otra vez')
            ->assertDontSee('se conserva')
            ->assertNoJavaScriptErrors();
    });

    it('keeps the answer to the week on the screen of a tablet, apart from the days that scroll under it', function (): void {
        $page = resizeTo(visitPage('attendance/kiosk', tabletLink($this->plant)), 1024, 768)->waitForText('Conectada');
        onKeypad(toPin($page), TABLET_PIN)->waitForText('Buenos días, Ana López.');
        $page->click('Ver mi semana')->waitForText('Su semana');

        // Scrolled to the top or to the days, «Confirmar mi semana» stays on the screen, a line above it.
        $visible = '() => { const box = [...document.querySelectorAll("button")].find((button) => button.textContent.trim() === "Confirmar mi semana").getBoundingClientRect(); return box.top >= 0 && box.bottom <= window.innerHeight; }';
        $page->assertScript('() => document.documentElement.scrollHeight > window.innerHeight', true)
            ->assertScript($visible, true)
            ->assertScript('() => { window.scrollTo(0, document.documentElement.scrollHeight / 3); return true; }', true)
            ->assertScript($visible, true)
            ->assertScript('() => getComputedStyle(document.querySelector("[data-kiosk-week-answer]")).borderTopWidth', '1px');

        // Writing the objection, the form flows with the page: the days it speaks of stay in view, not under a bar.
        $page->click('No estoy de acuerdo')
            ->waitForText('¿Qué no está bien en su semana?')
            ->assertScript('() => [...document.querySelectorAll("*")].every((box) => getComputedStyle(box).position !== "sticky")', true);
    });

    it('shows most days of the week above its answer on a landscape tablet, without scrolling', function (): void {
        $page = resizeTo(visitPage('attendance/kiosk', tabletLink($this->plant)), 1024, 768)->waitForText('Conectada');
        onKeypad(toPin($page), TABLET_PIN)->waitForText('Buenos días, Ana López.');
        $page->click('Ver mi semana')->waitForText('Su semana');

        // Each day whole between the top of the screen and the answer fixed at its foot.
        $page->assertScript('() => { const answer = document.querySelector("[data-kiosk-week-answer]").getBoundingClientRect().top; return [...document.querySelectorAll("[aria-labelledby=kiosk-week-days] li")].filter((day) => { const box = day.getBoundingClientRect(); return box.top >= 0 && box.bottom <= answer; }).length >= 4; }', true);
    });

    it('says «Total de la semana» on one line on the narrowest phone', function (): void {
        $page = resizeTo(visitPage('attendance/kiosk', tabletLink($this->plant), false, true), 320, 700)->waitForText('Conectada');
        onKeypad(toPin($page), TABLET_PIN)->waitForText('Buenos días, Ana López.');

        $page->click('Ver mi semana')->waitForText('Su semana')
            ->assertScript('() => { const title = document.getElementById("week-total-title"); return title.getBoundingClientRect().height < 2 * parseFloat(getComputedStyle(title).lineHeight); }', true)
            ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true);
    });
});
