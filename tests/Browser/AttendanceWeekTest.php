<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\QrToken;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\MarkReviewFactory;
use Database\Factories\Attendance\OvertimeDecisionFactory;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Notification;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Playwright\Playwright;
use Tests\Support\OfflineDeliveries;

beforeEach(function (): void {
    Playwright::setHost('localhost');
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
    // Eight hours on Monday and Tuesday, the two days she marked: Wednesday to Friday are rest days, so no day is left without cover.
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'minutes_by_weekday' => [1 => 480, 2 => 480, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0]]);
    // Last week: Monday 9:00 to 19:00 with an hour's break (an hour over), Tuesday 7:00 to 21:00 (14 hours).
    $monday = WeekPeriod::containing(CarbonImmutable::now()->subWeek(), 'America/Mexico_City')->start();
    foreach ([[MarkType::Start, 0, '09:00'], [MarkType::BreakStart, 0, '14:00'], [MarkType::BreakEnd, 0, '15:00'], [MarkType::End, 0, '19:00'], [MarkType::Start, 1, '07:00'], [MarkType::End, 1, '21:00']] as [$type, $day, $time]) {
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id,
            'type' => $type, 'marked_at' => $monday->addDays($day)->setTimeFromTimeString($time)->utc(),
        ]);
    }
});

afterEach(function (): void {
    Playwright::setHost(null);
});

it('opens «Mi semana» showing nothing of anybody until the device signs', function (bool $dark, bool $mobile): void {
    accessible(visitPage('attendance/week', '/me/acme/week', $dark, $mobile)
        ->assertSee('Vea su semana')
        ->assertSee('Ver mi semana')
        // A state screen, centered, with the way back to Marcar at the top (hallazgo 17): not a button in its body.
        ->assertPresent('header a[href$="/me/acme/punch"]')
        ->assertDontSee('Volver a Marcar')
        ->assertDontSee('Ana López')
        ->assertDontSee('Total de la semana'), 1);
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

/** Ana's phone, linked from the link RH sent her, then on Marcar, from where she opens her week and signs to see it. */
function anaSeesHerWeek(bool $dark = false): AwaitableWebpage
{
    $enroll = accessLinkPath(test()->ana->id);
    $page = visitPage('worker-access/link', $enroll, $dark, mobile: true, reach: fn (AwaitableWebpage $page) => withFingerprintReader($page));
    linkThePhone($page, test()->ana->id);

    return openPath($page, '/me/acme/punch')
        ->waitForText('Mi semana')
        ->click('nav[aria-label="Secciones del portal"] a:has-text("Mi semana")')
        ->waitForText('Ver mi semana')
        ->press('Ver mi semana')
        // Only the week read shows its total.
        ->waitForText('Total de la semana');
}

it('tells Ana how late she marked her start, when her schedule has a start time, and nothing on the other days', function (): void {
    // Monday starts at 08:00 and she marked at 09:00: an hour late, past the default tolerance of 10 minutes.
    AttendanceSchedule::query()->update(['starts_by_weekday' => [1 => 480, 2 => null, 3 => null, 4 => null, 5 => null, 6 => null, 7 => null]]);

    // A day with a lateness opens by itself.
    anaSeesHerWeek()->assertSee('Retardo de 1 h')
        ->assertDontSee('Retardo de 2 h')
        ->assertNoJavaScriptErrors();
});

it('tells Ana which of her marks were made without a connection and where RH\'s review of each stands', function (): void {
    $wednesday = WeekPeriod::containing(CarbonImmutable::now()->subWeek(), 'America/Mexico_City')->start()->addDays(2)->format('Y-m-d');
    OfflineDeliveries::accepted($this->ana, "{$wednesday} 09:00", qr: true);
    $end = OfflineDeliveries::accepted($this->ana, "{$wednesday} 17:00", MarkType::End);
    MarkReviewFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'mark_id' => $end->mark_id]);

    accessible(anaSeesHerWeek()->click('summary:has-text("09:00 a 17:00")')
        ->assertSee('Sin conexión · por verificar')
        ->assertSee('Sin conexión, no antes del QR del centro')
        ->assertSee('Verificada')
        ->assertSee('Sin conexión, hora declarada')
        ->assertNoJavaScriptErrors()
        ->assertScript(smallTouchTargets(), ''), 1);
});

it('shows Ana her week with its hours and notices, and confirms it with her fingerprint', function (bool $dark): void {
    $page = anaSeesHerWeek($dark);

    accessible($page->assertSee('Su semana')
        // Board 5: no name above the title, no paragraph under it, no year in the range, the total a plain figure.
        ->assertDontSee('Ana López')
        ->assertDontSee('Revise su semana')
        ->assertScript('() => document.querySelector(\'[aria-labelledby="week-total-title"]\').classList.contains("card")', false)
        ->assertScript('() => /\\d{4}/.test(document.querySelector(\'nav[aria-label="Otras semanas"]\').textContent)', false)
        ->assertSee('Total de la semana')
        ->assertSee('h ordinarias')
        // The status beside the title; the days folded, one line each (hallazgo 21).
        ->assertSee('Sin confirmar')
        ->assertSee('09:00 a 19:00')
        ->assertSee('h extra')
        ->assertSee('Un día pasó de 12 horas de trabajo.')
        ->assertSee('Su respuesta queda en un acta con su semana tal como la lee.')
        ->assertPresent('[aria-label="Semana anterior"]')
        ->assertDontSee('Evidencia')
        ->assertDontSee('Salida a comer')
        ->click('summary:has-text("09:00 a 19:00")')
        ->assertSee('Salida a comer')
        ->assertSee('Corregir este día')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]')
        ->assertScript(smallTouchTargets(), ''), 1);

    accessible($page->press('Confirmar mi semana')
        ->waitForText('La confirmó el')
        ->assertSee('Confirmada')
        ->assertDontSee('Al confirmar, RH ve')
        // Confirmed, the week keeps only «No estoy de acuerdo» at its foot.
        ->assertDontSee('Confirmar mi semana')
        ->assertDontSee('Firme con su llave')
        ->assertSee('No estoy de acuerdo')
        ->assertNoJavaScriptErrors(), 1);

    expect(WeeklyConfirmation::query()->sole()->status)->toBe(WeekStatus::Confirmed);
})->with(['light' => [false], 'dark' => [true]]);

it('answers at the foot with «Confirmar mi semana» and «No estoy de acuerdo», with no steps to read and sign', function (): void {
    anaSeesHerWeek()
        ->assertSee('Confirmar mi semana')
        ->assertSee('No estoy de acuerdo')
        ->assertDontSee('Lea su semana')
        ->assertDontSee('Firme con su llave')
        ->assertNoJavaScriptErrors();
});

it('moves Ana between her weeks with no signature once her key opened one, and asks for it again when her session ended', function (): void {
    $monday = WeekPeriod::containing(CarbonImmutable::now()->subWeek(), 'America/Mexico_City')->start();
    $before = $monday->subWeek()->toDateString();
    $page = anaSeesHerWeek();

    $page->click('[aria-label="Semana anterior"]')
        ->assertScript(eventually("() => location.pathname === '/me/acme/week/{$before}'"), true)
        ->waitForText('Total de la semana')
        ->assertDontSee('Ver mi semana')
        ->assertNoJavaScriptErrors();

    // Half an hour without use ends her session: the next week asks for her key again, never a 404 nor an empty week.
    $this->travel(config()->integer('worker_access.session.idle_minutes') + 1)->minutes();

    accessible($page->click('[aria-label="Semana siguiente"]')
        ->waitForText('Vea su semana')
        ->assertSee('Ver mi semana')
        ->assertDontSee('Total de la semana')
        ->assertDontSee('Ana López')
        ->assertNoJavaScriptErrors(), 1)
        ->press('Ver mi semana')
        ->waitForText('Total de la semana')
        ->assertSee('09:00 a 19:00');
});

it('tells Ana on each day with overtime whether it was authorized and RH\'s reason, opened by itself (criterio 2.10)', function (bool $dark): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);
    $monday = WeekPeriod::containing(CarbonImmutable::now()->subWeek(), 'America/Mexico_City')->start()->toDateString();
    OvertimeDecisionFactory::new()->notAuthorized()->create([
        'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'date' => $monday, 'minutes' => 60,
        'reason' => 'No había pedido de trabajo después de las 18:00.', 'decided_by' => memberOf($this->tenant, TenantRole::Hr)->id,
    ]);

    // Monday's hour over was not authorized; Tuesday's six wait.
    accessible(anaSeesHerWeek($dark)
        ->assertSee('Extra no autorizado')
        ->assertSee('Motivo: No había pedido de trabajo después de las 18:00.')
        ->assertSee('Extra por autorizar')
        ->assertDontSee('Extra autorizado')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]'), 1);
})->with(['light' => [false], 'dark' => [true]]);

it('shows Ana a day of approved vacations as vacations, not as a day without marks', function (bool $dark): void {
    $wednesday = WeekPeriod::containing(CarbonImmutable::now()->subWeek(), 'America/Mexico_City')->start()->addDays(2)->toDateString();
    LeaveRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'starts_on' => $wednesday, 'ends_on' => $wednesday, 'working_days' => 1]);

    accessible(anaSeesHerWeek($dark)
        ->assertSee('Vacaciones')
        ->assertPresent('[role="img"][aria-label*="miércoles ausente"]')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]'), 1);
})->with(['light' => [false], 'dark' => [true]]);

it('turns off «Confirmar mi semana» while a working day has no marks, says which and how to cover it, and still lets Ana object', function (bool $dark): void {
    // Wednesday to Friday are working days again, and she marked none of them.
    AttendanceSchedule::query()->update(['minutes_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 0, 7 => 0]]);

    accessible(anaSeesHerWeek($dark)
        ->assertSee('Días sin cubrir')
        ->assertSee('Faltan el miércoles')
        ->assertSee('Si ese día no trabajó, pida a Recursos Humanos que lo registre como permiso.')
        ->assertSee('Día sin cubrir')
        ->assertPresent('button:has-text("Confirmar mi semana")[disabled]')
        ->assertPresent('button:has-text("No estoy de acuerdo"):not([disabled])')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]')
        ->assertScript(smallTouchTargets(), ''), 1)
        // «Me faltó una marca» of the first day opens the sheet of that day, on a mark to add.
        ->click('section[aria-labelledby="week-uncovered-title"] li:first-child button')
        ->waitForText('Corregir el miércoles')
        ->assertSee('Falta: agregada por usted')
        ->assertNoJavaScriptErrors();
})->with(['light' => [false], 'dark' => [true]]);

it('turns off «Confirmar mi semana» while a mark of Ana waits in her phone, counts it, and still lets her object', function (bool $dark): void {
    $page = anaSeesHerWeek($dark);
    $page->assertPresent('button:has-text("Confirmar mi semana"):not([disabled])');

    queueMarkInPhone($page, $this->ana->id, $this->ana->id);

    accessible($page->assertSee('1 marca sin enviar')
        ->assertPresent('button:has-text("Confirmar mi semana")[disabled]')
        ->assertSee('Tiene marcas sin enviar en este teléfono. Abra la app con internet para enviarlas antes de confirmar.')
        ->assertPresent('button:has-text("No estoy de acuerdo"):not([disabled])')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]')
        ->assertScript(smallTouchTargets(), ''), 1);
})->with(['light' => [false], 'dark' => [true]]);

it('does not turn it off for a mark that waits in the same phone for another person', function (): void {
    $page = anaSeesHerWeek();

    queueMarkInPhone($page, $this->ana->id, EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id])->id);

    $page->assertDontSee('marca sin enviar')
        ->assertPresent('button:has-text("Confirmar mi semana"):not([disabled])')
        ->assertDontSee('Tiene marcas sin enviar en este teléfono');
});

it('lets Ana say what is not right, with her reason', function (): void {
    $page = anaSeesHerWeek();

    accessible($page->press('No estoy de acuerdo')
        ->waitForText('¿Qué no está bien en su semana?'), 1)
        ->fill('reason', 'El martes salí a las 20:00, no a las 21:00.')
        ->press('Enviar mi objeción')
        ->waitForText('La objetó el')
        ->assertSee('Objetada')
        ->assertSee('El martes salí a las 20:00, no a las 21:00.')
        ->assertDontSee('Confirmar mi semana')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(WeeklyConfirmation::query()->sole())->status->toBe(WeekStatus::Disputed)->reason->toBe('El martes salí a las 20:00, no a las 21:00.');
});

// «Cancelar» of the sheet asks as a pull or Esc do (BottomSheet): with something written, «¿Descartar los cambios?»; untouched, it closes.
it('asks before «Cancelar» throws away the reason Ana wrote, and closes at once when she wrote nothing', function (): void {
    $page = anaSeesHerWeek();

    $page->press('No estoy de acuerdo')
        ->waitForText('¿Qué no está bien en su semana?')
        ->fill('reason', 'El martes salí a las 20:00.')
        ->press('Cancelar')
        ->assertSee('Lo que escribió se pierde si cierra ahora.')
        ->press('Seguir editando')
        ->assertValue('#dispute-reason', 'El martes salí a las 20:00.')
        ->assertScript(eventually('() => document.querySelectorAll("[role=dialog]").length === 1'), true)
        ->press('Cancelar')
        ->press('Descartar')
        ->assertMissing('[data-bottom-sheet]')
        ->press('No estoy de acuerdo')
        ->waitForText('¿Qué no está bien en su semana?')
        ->press('Cancelar')
        ->assertMissing('[data-bottom-sheet]')
        ->assertDontSee('¿Descartar los cambios?')
        ->assertNoJavaScriptErrors();
});

it('shows Ana her week again when RH corrected it after she opened it, and lets her confirm the new one', function (): void {
    $page = anaSeesHerWeek();
    $tuesdayEnd = AttendanceMark::query()->where('type', MarkType::End)->orderByDesc('marked_at')->firstOrFail();
    AttendanceMark::factory()->correcting($tuesdayEnd)->create(['marked_at' => $tuesdayEnd->marked_at?->subHour()]);

    accessible($page->press('Confirmar mi semana')
        ->waitForText('Su semana cambió desde que la abrió')
        // The day with a correction opens by itself.
        ->assertSee('Corregida por RH')
        ->assertSee('Sin confirmar')
        ->assertNoJavaScriptErrors(), 1);
    expect(WeeklyConfirmation::query()->count())->toBe(0);

    $page->press('Confirmar mi semana')->waitForText('La confirmó el');
    expect(WeeklyConfirmation::query()->sole()->status)->toBe(WeekStatus::Confirmed);
});

it('lets Ana ask RH to correct a mark of a week she confirmed; once RH approves, her week shows it and asks her again', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));
    $page = anaSeesHerWeek();
    $page->press('Confirmar mi semana')->waitForText('La confirmó el');

    $sheet = accessible(opensTuesday($page)
        ->assertSee('Cambie solo lo que esté mal. Hora de 24 horas.')
        ->assertSee('Registrada 21:00'), 1);

    typeTime($sheet, '[role="dialog"] li:last-child input', '20:00')
        ->fill('reason', 'El martes salí a las 20:00, el QR no cargaba.')
        ->assertSee('07:00 a 20:00: 13 h.')
        ->press('Enviar la corrección del día')
        ->waitForText('Su solicitud llegó a Recursos Humanos')
        ->assertSee('Sus solicitudes de corrección')
        ->assertSee('Pendiente')
        ->assertSee('Antes 21:00')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]')
        ->assertScript(smallTouchTargets(), '');

    // On a phone the list is the page: the row opens the request.
    openPath($page, '/admin/acme/attendance/corrections')
        ->click('Ana López')
        ->waitForText('El martes salí a las 20:00, el QR no cargaba.')
        // The panel says first that her confirmed week reopens.
        ->waitForText('Su semana se reabre para que la responda')
        ->click('#approve-correction')
        ->waitForText('Solicitud aprobada');

    $monday = WeekPeriod::containing(CarbonImmutable::now()->subWeek(), 'America/Mexico_City')->start()->toDateString();
    // Her session by key is still open: the week shows with no signature.
    openPath($page, "/me/acme/week/{$monday}")
        ->waitForText('Total de la semana')
        ->assertSee('Sin confirmar')
        ->assertSee('Corregida por RH')
        ->assertSee('Motivo de la corrección: El martes salí a las 20:00, el QR no cargaba.')
        ->assertSee('Aprobada')
        ->assertSee('Confirmar mi semana')
        ->assertNoJavaScriptErrors();

    expect(WeeklyConfirmation::query()->sole()->status)->toBe(WeekStatus::Pending);
});

/** «Corregir este día» of Tuesday, the day she marked from 07:00 to 21:00. */
function opensTuesday(AwaitableWebpage $page): AwaitableWebpage
{
    return $page->click('summary:has-text("07:00 a 21:00")')
        ->click('details:has(summary:has-text("07:00 a 21:00")) button:has-text("Corregir este día")')
        ->waitForText('Corregir el martes');
}

it('does not let «Listo» leave a required hour empty on a phone, and says to pick one', function (): void {
    $field = '[role="dialog"] li:last-child input';
    $page = opensTuesday(anaSeesHerWeek());

    $page->click($field)
        ->fill('input[id$="-typed"]', '')
        ->press('Listo')
        ->assertSee('Elija una hora: no puede quedar vacía.')
        ->assertValue($field, '21:00')
        ->fill('input[id$="-typed"]', '20:00')
        ->assertDontSee('no puede quedar vacía')
        ->press('Listo')
        ->assertMissing('input[id$="-typed"]')
        ->assertValue($field, '20:00')
        ->assertNoJavaScriptErrors();
});

it('does not let Ana send hours that do not fit, says why and takes them once they do', function (bool $dark): void {
    $page = typeTime(opensTuesday(anaSeesHerWeek($dark)), '[role="dialog"] li:last-child input', '06:00')
        ->fill('reason', 'Marqué mi salida a la hora equivocada.');

    accessible($page->assertSee('Estas horas no cuadran')
        ->assertSee('Su salida (06:00) queda antes de su entrada (07:00).')
        ->assertSee('La salida fue después de medianoche, al día siguiente')
        ->assertPresent('[role="dialog"] button[type="submit"][aria-disabled="true"]')
        // The field of the hour that does not fit is marked, and the way to be able to send is said.
        ->assertPresent('[role="dialog"] li:last-child input[aria-invalid="true"][aria-describedby*="correction-day-problem"]')
        ->assertSee('Corrija la hora marcada o agregue la marca que falta para poder enviar.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]')
        ->assertScript(smallTouchTargets(), ''), 1);

    // A mark that was missing: its type, and the way to take it back.
    accessible($page->press('Me faltó una marca')
        ->assertSee('¿Qué marca le faltó?')
        ->assertSee('Me faltó otra marca')
        ->press('Quitar')
        ->assertDontSee('¿Qué marca le faltó?')
        ->click('[role="dialog"] [role="checkbox"]')
        ->assertSee('Así quedaría su día')
        ->assertDontSee('Estas horas no cuadran')
        ->assertMissing('[role="dialog"] input[aria-invalid="true"]')
        ->press('Enviar la corrección del día')
        ->waitForText('Su solicitud llegó a Recursos Humanos')
        ->assertMissing('[role="dialog"]')
        // The day says it waits, open.
        ->assertSee('Corrección pendiente'), 1);

    expect(CorrectionRequest::query()->sole()->proposed_at->setTimezone('America/Mexico_City')->format('N H:i'))->toBe('3 06:00');
})->with(['light' => [false], 'dark' => [true]]);

it('speaks to Ana in usted in the time sheet of a mark, headed by the mark it is of', function (): void {
    opensTuesday(anaSeesHerWeek())
        ->click('[role="dialog"] li:last-child input')
        ->assertSeeIn('[role="dialog"]:has(input[id$="-typed"]) h2', 'Salida')
        ->assertSee('Toque la hora y después los minutos.')
        ->fill('input[id$="-typed"]', '99')
        ->keys('input[id$="-typed"]', 'Tab')
        ->assertSee('No es una hora: escríbala como 07:30.')
        ->assertNoJavaScriptErrors();
});

it('keeps the sheet of a day with hours that do not fit inside the screen, from a small phone to a computer', function (int $width): void {
    $page = typeTime(opensTuesday(anaSeesHerWeek()), '[role="dialog"] li:last-child input', '06:00');
    $page->resize($width, 800);

    $page->assertSee('Estas horas no cuadran')
        ->assertScript(eventually('() => [...document.querySelectorAll(\'[role="dialog"], [role="dialog"] *\')].every((box) => box.getBoundingClientRect().right <= window.innerWidth + 1)'), true)
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
})->with([320, 375, 768, 1024]);

it('lets Ana ask for a forgotten night shift: every mark past midnight said as of the next day, all of one day', function (): void {
    $wednesday = WeekPeriod::containing(CarbonImmutable::now()->subWeek(), 'America/Mexico_City')->start()->addDays(2);
    AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::Start, 'marked_at' => $wednesday->setTime(22, 0)->utc()]);
    $row = fn (int $place, string $inside): string => "[role=\"dialog\"] ul > li:nth-child({$place}) {$inside}";
    $hour = 'input[id^="correction-time-"]';

    $page = anaSeesHerWeek()
        ->click('details:has(summary:has-text("22:00")) button:has-text("Corregir este día")')
        ->waitForText('Corregir el miércoles')
        ->press('Me faltó una marca')
        ->click($row(2, 'label:has(input[value="break_start"])'));

    typeTime($page, $row(2, $hour), '02:00')
        ->press('Me faltó otra marca')
        ->click($row(2, '[role="checkbox"]'));

    typeTime($page, $row(3, $hour), '02:30')
        ->click($row(3, '[role="checkbox"]'))
        ->press('Me faltó otra marca');

    typeTime($page, $row(4, $hour), '06:00')
        ->fill('reason', 'Olvidé marcar toda mi noche después de entrar.')
        ->click($row(4, '[role="checkbox"]'));

    $page->assertSee('22:00 a 06:00 con comida de 02:00 a 02:30: 7 h 30 min.')
        ->press('Enviar la corrección del día')
        ->waitForText('Su solicitud llegó a Recursos Humanos')
        ->assertNoJavaScriptErrors();

    expect(CorrectionRequest::query()->get()->map(fn (CorrectionRequest $request): ?string => $request->day?->toDateString())->all())
        ->toBe(array_fill(0, 3, $wednesday->toDateString()));
});

it('lets a person whose mark was refused ask RH from Marcar to add it', function (): void {
    $enroll = accessLinkPath($this->ana->id);
    $page = visitPage('worker-access/link', $enroll, mobile: true, reach: fn (AwaitableWebpage $page) => withFingerprintReader($page));
    linkThePhone($page, $this->ana->id);

    // On site, outside the zone of the center (a code read, so the key comes straight after): the mark is refused.
    AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    standingAt($page, 19.4336, -99.1332);
    accessible(openPath($page, '/me/acme/punch?q='.QrToken::issue($this->tenant->id, $this->plant->id, CarbonImmutable::now()))
        ->waitForText(', Ana')
        ->press('button:has-text("Entrada")')
        ->waitForText('Pedir una corrección')
        ->press('Pedir una corrección')
        ->waitForText('¿Qué marca le faltó?'), 1)
        ->click('label:has(input[value="start"])')
        ->fill('reason', 'Llegué a tiempo pero el teléfono no marcó.')
        ->press('Enviar la corrección del día')
        ->waitForText('Su solicitud llegó a Recursos Humanos')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(CorrectionRequest::query()->sole())->type->toBe(MarkType::Start)->mark_id->toBeNull();
});

it('shows nothing of Ana\'s week on «Atrás» once she said «No soy» or left: the history of the phone is forgotten', function (string $how): void {
    $before = WeekPeriod::containing(CarbonImmutable::now()->subWeek(), 'America/Mexico_City')->start()->subWeek()->toDateString();
    // The week before comes with the page (her session by key): it is in the page's history entry.
    $page = anaSeesHerWeek()->click('[aria-label="Semana anterior"]')
        ->assertScript(eventually("() => location.pathname === '/me/acme/week/{$before}'"), true)
        ->waitForText('Total de la semana');

    // To Marcar within the app (Inertia, the bar's Inicio), so «Atrás» of the browser comes back to the week from the history of the page, not from the server.
    $page->click('nav[aria-label="Secciones del portal"] a[href$="/me/acme/punch"]')->waitForText('No soy Ana');
    $how === 'not me'
        ? $page->press('No soy Ana')->waitForText('Marcar su jornada')
        : $page->click('nav[aria-label="Secciones del portal"] a[href$="/me/acme/account"]')->waitForText('Su cuenta')->press('Salir')->waitForText('Entre a su portal');

    // «Atrás» until the address of that week.
    $page->assertScript(<<<JS
        () => new Promise((resolve) => {
            const step = (tries) => {
                if (location.pathname === '/me/acme/week/{$before}') return resolve(true);
                if (tries === 0) return resolve(location.pathname);
                history.back();
                setTimeout(() => step(tries - 1), 700);
            };
            step(6);
        })
        JS, true)
        ->waitForText('Vea su semana')
        ->assertDontSee('Ana López')
        ->assertDontSee('Total de la semana')
        ->assertNoJavaScriptErrors();
})->with(['not me', 'leave']);

it('is the tab Mi semana of the portal for the person of the session, with its steps above the bar and no «Atrás»', function (bool $dark): void {
    accessible(anaSeesHerWeek($dark)
        ->assertSeeIn('nav[aria-label="Secciones del portal"] [aria-current="page"]', 'Mi semana')
        ->assertNotPresent('header a[href$="/me/acme/punch"]')
        ->assertScript(<<<'JS'
            () => {
                const bar = document.querySelector('[data-slot="worker-tab-bar"]').getBoundingClientRect();
                const steps = [...document.querySelectorAll('[data-slot="portal-actions"] button')];

                return steps.length > 0 && steps.every((step) => step.getBoundingClientRect().bottom <= bar.top);
            }
            JS, true)
        ->assertScript(spilledOut(), ''), 1);
})->with(['light' => [false], 'dark' => [true]]);

/** Ana also worked last Wednesday 09:14 to 18:00: 8 h 46 min, the longest range and duration a day row holds, on a rest day. */
function anaWorkedLastWednesday(): void
{
    $wednesday = WeekPeriod::containing(CarbonImmutable::now()->subWeek(), 'America/Mexico_City')->start()->addDays(2);
    foreach ([[MarkType::Start, '09:14'], [MarkType::End, '18:00']] as [$type, $time]) {
        AttendanceMark::factory()->create([
            'tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'work_center_id' => test()->plant->id,
            'type' => $type, 'marked_at' => $wednesday->setTimeFromTimeString($time)->utc(),
        ]);
    }
}

it('keeps each amount of hours under the total with its word on a 375 px phone: the line breaks only between them', function (): void {
    anaWorkedLastWednesday();

    anaSeesHerWeek()
        ->assertScript('() => window.innerWidth', 375)
        ->assertSee('8 h 46 min en descanso')
        ->assertScript(brokenRuns('[aria-labelledby="week-total-title"] p', '(\\d+ h( \\d+ min)?|\\d+ min) [a-z ]*[a-z]'), '')
        ->assertNoJavaScriptErrors();
});

it('keeps the range and the hours of each day on one line on a 375 px phone, inside the screen', function (): void {
    anaWorkedLastWednesday();

    anaSeesHerWeek()
        ->assertScript('() => window.innerWidth', 375)
        ->assertSee('09:14 a 18:00')
        ->assertScript(brokenRuns('#week-days-title + ol summary', '\\d{2}:\\d{2} a \\d{2}:\\d{2}|\\d+ h( \\d+ min)?'), '')
        ->assertScript('() => [...document.querySelectorAll("#week-days-title + ol summary *")].every((box) => box.getBoundingClientRect().right <= window.innerWidth)', true)
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertNoJavaScriptErrors();
});

it('lets Ana download her record as a PDF for the period she picks, last month by default (board «Asistencia — 2026-12-16», 5)', function (bool $dark): void {
    $page = anaSeesHerWeek($dark)
        ->assertSeeIn('[data-test="my-record"]', 'Descargue sus marcas, horas e incidencias en PDF, como las ve la autoridad. Nunca lleva su ubicación.')
        ->press('Descargar mi registro')
        ->waitForText('¿Qué periodo?')
        ->assertSee('Esta semana')
        ->assertSee('Los últimos 12 meses')
        ->assertScript("() => document.querySelector('input[name=\"period\"]:checked')?.value", 'last_month');

    accessible($page, 1)
        ->click('label:has-text("Los últimos 12 meses")')
        ->press('Descargar PDF')
        ->assertScript(eventually("() => performance.getEntriesByType('resource').some((entry) => entry.name.includes('/me/acme/week/record?period=year'))"), true)
        ->assertScript(eventually("() => document.body.textContent.includes('¿Qué periodo?') === false"), true)
        ->assertNoJavaScriptErrors();
})->with(['light' => [false], 'dark' => [true]]);

it('tells Ana when her PDF could not be prepared, and tries again from the same sheet', function (): void {
    $page = anaSeesHerWeek()->press('Descargar mi registro')->waitForText('¿Qué periodo?');
    // Her session ends while the sheet is open: the server refuses the record.
    $this->travel(config()->integer('worker_access.session.idle_minutes') + 1)->minutes();

    accessible($page->press('Descargar PDF')
        ->waitForText('No se pudo preparar su PDF. Revise su conexión e inténtelo de nuevo.')
        ->assertSee('Intentar de nuevo')
        ->assertNoJavaScriptErrors(), 1);
});
