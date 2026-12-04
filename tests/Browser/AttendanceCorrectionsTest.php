<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\OfflineRejection;
use App\Modules\Attendance\Enums\ReviewFlag;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\MarkReview;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Tests\Support\OfflineDeliveries;

/** The panel of the company RH signed in to, with Ana, who forgot to mark yesterday's start. */
function correctionsPanel(): array
{
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create();
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Ana López', 'job_title' => 'Operadora']);
    $yesterday = CarbonImmutable::now('America/Mexico_City')->subDay()->startOfDay();
    AttendanceMark::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'work_center_id' => $plant->id, 'type' => MarkType::End, 'marked_at' => $yesterday->setTime(18, 0)->utc()]);

    return [$url, $ana, $yesterday];
}

function forgottenStart(Employee $ana, CarbonImmutable $day): CorrectionRequest
{
    return CorrectionRequest::factory()->create([
        'tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'type' => MarkType::Start,
        'proposed_at' => $day->setTime(9, 0)->utc(), 'reason' => 'Olvidé marcar mi entrada, el QR no cargaba.',
    ]);
}

it('tells what backs a request: the same weekday the last 4 weeks, what the phone tried that day, the requests before and how late it was asked', function (int $width): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    foreach ([1, 2, 3, 4] as $weeks) {
        $day = $yesterday->subWeeks($weeks);
        AttendanceMark::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id, 'type' => MarkType::Start, 'marked_at' => $day->setTime(8, $weeks)->utc()]);
    }
    App\Modules\Attendance\Models\AttendanceOfflineMark::factory()->rejected(OfflineRejection::TicketExpired)->create([
        'tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id, 'mark_type' => MarkType::Start,
        'declared_at' => $yesterday->setTime(8, 58)->utc(), 'received_at' => now()->subHour(),
    ]);
    forgottenStart($ana, $yesterday);

    visit("{$url}/attendance/corrections")->resize($width, 900)
        ->assertSee('Qué la respalda')
        ->assertSee('Los últimos 4 ')
        ->assertSee('entró entre las 08:01 y las 08:04.')
        ->assertSee('Ese día su teléfono intentó entregar una entrada de las 08:58 y no se aceptó: su boleto ya había vencido.')
        ->assertSee('Es su primera solicitud en')
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertNoJavaScriptErrors();
})->with(['1350 px' => 1350, '2000 px' => 2000]);

it('labels the hours of the day before and after a request without two labels touching', function (int $width): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    forgottenStart($ana, $yesterday);

    resizeTo(visit("{$url}/attendance/corrections")->assertSee('Qué la respalda'), $width)
        ->assertSee('antes y después en la misma escala')
        ->assertScript(axisLabelsApart(), true);
})->with([1280, 1350, 2000]);

it('draws what a request to add a start fills: the stretch before the end, open, not one after it', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    forgottenStart($ana, $yesterday);

    resizeTo(visit("{$url}/attendance/corrections")->assertSee('Qué la respalda'), 1350)
        ->assertSee('antes y después en la misma escala')
        ->assertScript(<<<'JS'
            () => {
                const today = [...document.querySelectorAll('[role="group"]')].find((row) => row.getAttribute('aria-label').includes('sin marca de entrada'));
                const end = [...today.querySelectorAll('span[tabindex="0"]')].find((part) => part.className.includes('size-3')).getBoundingClientRect();
                const open = [...today.querySelectorAll('span[tabindex="0"]')].find((part) => part.className.includes('repeating-linear-gradient')).getBoundingClientRect();
                return open.right <= end.left + end.width / 2 + 1 && open.left < end.left;
            }
            JS, true);
});

it('shows RH the queue of corrections with its states and each request', function (bool $dark, bool $mobile): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    forgottenStart($ana, $yesterday);

    $page = visitPage('attendance/corrections', "{$url}/attendance/corrections", $dark, $mobile)
        ->assertSee('Correcciones')
        ->assertSee('Pendientes')
        ->assertSee('Ana López')
        ->assertSee('Operadora')
        ->assertSee('Sin entrada → 09:00')
        ->assertSee('Nueva');

    // Below 1240 px the list is the page and the row opens the request in its own; from there on they sit side by side.
    if ($mobile) {
        $page->assertDontSee('Aprobar solicitud')
            ->click('Ana López')->waitForText('Ana pide agregar su entrada')->assertSee('Todas las solicitudes')
            ->assertDontSee('Sin entrada → 09:00');
        pageIsHealthy($page, true);
    }

    $page->assertSee('Ana pide agregar su entrada')
        ->assertSee('Olvidé marcar mi entrada, el QR no cargaba.')
        ->assertSee('Sin entrada')
        ->assertSee('Entrada a las 09:00')
        ->assertSee('antes y después en la misma escala')
        ->assertSee('En el registro')
        ->assertSee('Cómo queda')
        ->assertSee('Si lo resuelves así')
        ->assertSee('No se reabre ninguna semana')
        ->assertSee('Ese día no tenía horario fijado')
        ->assertSee('Aprobar solicitud')
        ->assertSee('Rechazar')
        ->assertNoJavaScriptErrors();
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('shows an empty queue with what will appear in it', function (bool $dark): void {
    [$url] = correctionsPanel();

    visitPage('attendance/corrections', "{$url}/attendance/corrections", $dark)
        ->assertSee('No hay correcciones pendientes')
        ->assertSee('Cuando alguien pida cambiar una marca, aparece aquí agrupada por día.')
        ->assertSee('Ver el resumen')
        // With no request to show there is no detail beside it: the empty queue takes the whole width, leaving no hole.
        ->assertScript('() => { const empty = [...document.querySelectorAll("h2, h3")].find((title) => title.textContent === "No hay correcciones pendientes").closest("section").getBoundingClientRect(); const header = document.querySelector("h1").closest("[data-slot=page-body] > div").getBoundingClientRect(); return empty.width > header.width * 0.8; }', true);
})->with(['light' => [false], 'dark' => [true]]);

it('lets RH approve a request with its effect in view, adding the mark', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    $request = forgottenStart($ana, $yesterday);

    // Nothing is asked before deciding: approving is one click, and the queue moves on to the next one.
    accessible(visit("{$url}/attendance/corrections")
        ->assertSee('Entrada a las 09:00'), 1)
        ->click('#approve-correction')
        ->waitForText('Solicitud aprobada')
        ->assertSee('No hay correcciones pendientes')
        ->click('nav[aria-label="Estado de las solicitudes"] a[href$="status=approved"]')
        ->waitForText('1 marca corregida: 09:00.')
        ->assertDontSee('No hay correcciones pendientes')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect($request->fresh()?->status)->toBe(CorrectionStatus::Approved)
        ->and(AttendanceMark::query()->whereKey($request->fresh()?->resulting_mark_id)->sole()->type)->toBe(MarkType::Start);
});

it('asks RH for a note to reject, and keeps it with the request', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    $request = forgottenStart($ana, $yesterday);

    // Rejecting opens its dialog with the note for the person, which the server asks for.
    $page = visit("{$url}/attendance/corrections")
        ->click('#reject-correction')
        ->waitForText('Nota para Ana')
        // A rejection cannot be undone (DESIGN.md, «Destructive»): its button says so in its color, as revoking a screen does.
        ->assertScript('() => document.querySelector(\'[role="dialog"] button[type="submit"]\').className.includes("bg-destructive")', true)
        ->click('button:has-text("Rechazar solicitud")')
        ->waitForText('El campo nota es obligatorio')
        ->fill('note', 'La cámara dice que llegaste a las 9:20.')
        ->click('button:has-text("Rechazar solicitud")')
        ->waitForText('Solicitud rechazada');

    $page->click('nav[aria-label="Estado de las solicitudes"] a[href$="status=rejected"]')
        ->waitForText('La cámara dice que llegaste a las 9:20.')
        ->assertSee('Rechazada: entrada 09:00; no se agregó.')
        ->assertNoJavaScriptErrors();
    expect($request->fresh()?->status)->toBe(CorrectionStatus::Rejected);
});

it('tells whoever tries to reject their own request why not, and keeps the dialog open with the note (criterio 5.4)', function (): void {
    $me = App\Models\User::factory()->create(['email' => 'ana.lopez@acme.test']);
    $url = signInToPanel($me);
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    // Someone else of RH can decide: the owner may not decide on their own record.
    memberOf($tenant, TenantRole::Hr);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::factory()->for($tenant)->create()->id, 'name' => 'Ana López', 'email' => 'ana.lopez@acme.test']);
    $request = forgottenStart($ana, CarbonImmutable::now('America/Mexico_City')->subDay()->startOfDay());

    visit("{$url}/attendance/corrections")
        ->click('#reject-correction')
        ->waitForText('Nota para Ana')
        ->fill('note', 'Ese día no hubo falla del lector.')
        ->click('button:has-text("Rechazar solicitud")')
        ->waitForText('No puedes resolver ni corregir tu propio registro de asistencia')
        // Closing would set its state at once, before its way out: it stays open.
        ->assertPresent('[role="dialog"][data-state="open"]')
        ->assertSee('Nota para Ana')
        ->assertValue('note', 'Ese día no hubo falla del lector.')
        ->assertNoJavaScriptErrors();
    expect($request->fresh()?->status)->toBe(CorrectionStatus::Pending);
});

it('warns before RH approves what the server would refuse, and keeps the approval from being sent', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    // Ana\'s end is at 18:00: an end asked for 08:00 would come before any start of the day.
    CorrectionRequest::factory()->create([
        'tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'type' => MarkType::End,
        'proposed_at' => $yesterday->setTime(8, 0)->utc(), 'reason' => 'Salí a las 8, olvidé marcar mi salida.',
    ]);

    visit("{$url}/attendance/corrections")
        ->assertSee('Así el día no queda en orden')
        ->assertScript('() => document.querySelector("#approve-correction").disabled', true)
        ->assertSee('Rechazar')
        ->assertNoJavaScriptErrors();
});

it('shows each request of the queue in its turn, with its own effect, without leaving the page', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    forgottenStart($ana, $yesterday);
    $bob = EmployeeFactory::new()->create(['tenant_id' => $ana->tenant_id, 'work_center_id' => $ana->work_center_id, 'name' => 'Bob Díaz', 'job_title' => 'Almacenista']);
    CorrectionRequest::factory()->create([
        'tenant_id' => $ana->tenant_id, 'employee_id' => $bob->id, 'type' => MarkType::Start,
        'proposed_at' => $yesterday->setTime(10, 0)->utc(), 'reason' => 'El QR no cargaba.', 'created_at' => now()->addMinute(),
    ]);

    visit("{$url}/attendance/corrections")
        ->assertSee('Ana pide agregar su entrada')
        ->click('Bob Díaz')
        ->waitForText('Bob pide agregar su entrada')
        ->assertSee('Entrada a las 10:00')
        ->assertSee('Seguiría sin salida')
        ->assertNoJavaScriptErrors();
});

it('shows a viewer the request and its effect, without the decision', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    forgottenStart($ana, $yesterday);
    $this->actingAs(memberOf(Tenant::query()->where('slug', 'acme')->sole(), TenantRole::Viewer));

    visitPage('attendance/corrections', "{$url}/attendance/corrections")
        ->assertSee('Si lo resuelves así')
        ->assertSee('Solo el dueño y RH resuelven las solicitudes')
        ->assertSee('Solo lectura')
        ->assertSee('Tu rol puede ver esta pantalla, pero no modificar nada. Pide al dueño o a RH que te den permiso de edición.')
        ->assertDontSee('Aprobar solicitud');
});

/** Ana marked yesterday at 00:36–00:43 by mistake and asks for the day as it was, leaving at `$leaving`. */
function wholeDay(Employee $ana, CarbonImmutable $day, string $leaving): void
{
    // The day after has its start, so the record around the day asked is in order.
    AttendanceMark::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id, 'type' => MarkType::Start, 'marked_at' => $day->setTime(9, 0)->utc()]);
    $day = $day->subDays(2);

    foreach ([[MarkType::Start, '00:36', '08:56'], [MarkType::BreakStart, '00:37', '12:58'], [MarkType::BreakEnd, '00:39', '14:06'], [MarkType::End, '00:43', $leaving]] as [$type, $was, $asked]) {
        $mark = AttendanceMark::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id, 'type' => $type, 'marked_at' => $day->setTimeFromTimeString($was)->utc()]);
        CorrectionRequest::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'mark_id' => $mark->id, 'type' => $type, 'proposed_at' => $day->setTimeFromTimeString($asked)->utc(), 'day' => $day->toDateString(), 'reason' => 'Me equivoqué']);
    }
}

it('lets RH resolve a whole day, mark by mark, seeing how it stays', function (bool $dark, bool $mobile): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    wholeDay($ana, $yesterday, '18:58');

    $page = visitPage('attendance/corrections', "{$url}/attendance/corrections", $dark, $mobile)
        ->assertSee('4 marcas')
        ->assertSee('00:36–00:43 → 08:56–18:58');

    if ($mobile) {
        $page->click('Ana López')->waitForText('Ana pide corregir su');
    }

    $page->assertSee('8 h 54 min')
        ->assertSee('Comida de 12:58 a 14:06')
        ->assertSee('Aprobar las 4 marcas')
        ->click('#correction-detail ul > li:last-child label:has-text("Rechazar")')
        ->assertSee('Aprobar 3 y rechazar 1')
        ->assertSee('Así el día no queda en orden');
    pageIsHealthy($page, $mobile);
})->with(['light, desktop' => [false, false], 'dark, phone' => [true, true]]);

it('lets RH reject only the mark that does not fit, and the rest keep waiting', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    wholeDay($ana, $yesterday, '06:58');

    visit("{$url}/attendance/corrections")
        ->assertSee('La salida pedida (06:58) no cuadra con el resto del día')
        ->assertSee('Salida a las 06:58')
        ->assertSee('Antes del regreso de comer, 14:06')
        ->assertSee('La salida queda antes del regreso de comer')
        ->assertSeeIn('#correction-detail ul > li:last-child', 'No cuadra')
        // Nothing to approve while it does not fit: the foot offers rejecting that mark alone, or the whole day.
        ->assertMissing('#approve-correction')
        ->assertSeeIn('#reject-correction', 'Rechazar todo')
        ->click('#reject-alone')
        ->waitForText('Nota para Ana')
        ->fill('note', 'La salida fue a las 6:58 de la tarde: 18:58.')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Solicitud rechazada')
        ->assertSee('3 marcas')
        ->assertNoJavaScriptErrors();

    expect(CorrectionRequest::query()->where('status', CorrectionStatus::Pending)->count())->toBe(3);
});

it('fits the way to reject one mark alone on a small phone, with the longest of its names', function (bool $dark): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    wholeDay($ana, $yesterday, '18:58');
    // A return from the meal asked before the entry is the one that does not fit.
    CorrectionRequest::query()->where('type', MarkType::BreakEnd)->sole()->update(['proposed_at' => $yesterday->subDays(2)->setTime(8, 0)->utc()]);

    $page = visitPage('attendance/corrections', "{$url}/attendance/corrections", $dark, mobile: true)->click('Ana López')->waitForText('Ana pide corregir su');
    $page = resizeTo($page, 320, 800)->assertSee('Rechazar solo el regreso de comer');

    pageIsHealthy($page, true);
    $page->assertScript('() => [...document.querySelectorAll("#reject-alone, #reject-correction")].every((button) => { const box = button.getBoundingClientRect(); const card = document.querySelector("#correction-detail").getBoundingClientRect(); return box.left >= card.left && box.right <= card.right && button.scrollWidth <= button.clientWidth; })', true)
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    $page->screenshot(fullPage: true, filename: 'zz-foot-'.($dark ? 'dark' : 'light'));
})->with(['light' => [false], 'dark' => [true]]);

/** A mark Ana made without a connection yesterday at a local time, in the queue to verify. */
function anaOffline(Employee $ana, CarbonImmutable $day, string $time = '09:00', bool $qr = false, array $flags = []): void
{
    OfflineDeliveries::accepted($ana, $day->setTimeFromTimeString($time)->format('Y-m-d H:i'), qr: $qr, flags: $flags, justification: 'Se me fue la señal en el túnel.');
}

it('shows RH the marks made without a connection with their badge, flags and every hour, in light, dark, desktop and phone', function (bool $dark, bool $mobile): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    anaOffline($ana, $yesterday, qr: true, flags: [ReviewFlag::NoPosition, ReviewFlag::DeclaredAdjusted]);

    $page = visitPage('attendance/corrections', "{$url}/attendance/corrections?status=offline", $dark, $mobile)
        ->assertSee('Sin conexión por verificar')
        ->assertSee('Sin posición')
        ->assertSee('La hora contada no es la declarada');

    if ($mobile) {
        $page->assertDontSee('Verificar no cambia la marca')
            ->click('Ana López')->waitForText('Ana López marcó su entrada sin conexión')->assertSee('Todas las marcas sin conexión');
        pageIsHealthy($page, true);
    }

    $page->assertSee('Ana López marcó su entrada sin conexión')
        ->assertSee('Sin conexión · por verificar')
        ->assertSee('Hora declarada')
        ->assertSee('Sin conexión desde')
        ->assertSee('No antes de')
        ->assertSee('Firmada con su llave de acceso')
        ->assertSee('Se me fue la señal en el túnel.')
        ->assertSee('Verificar no cambia la marca')
        ->assertSee('Es incorrecta')
        ->assertSee('Verificar');
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('shows the tab of marks made without a connection empty, with what will appear in it', function (): void {
    [$url] = correctionsPanel();

    visitPage('attendance/corrections', "{$url}/attendance/corrections?status=offline")
        ->assertSee('Nada por verificar')
        ->assertSee('Las que lleguen aparecerán aquí.');
});

it('lets RH verify a mark made without a connection, which leaves the queue', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    anaOffline($ana, $yesterday);

    accessible(visit("{$url}/attendance/corrections?status=offline")
        ->assertSee('Sin conexión · por verificar'), 1)
        ->click('#verify-mark')
        ->waitForText('Marca verificada.')
        ->assertSee('Nada por verificar')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(MarkReview::query()->sole()->note)->toBeNull();
});

it('lets RH say a mark is incorrect with its note and the right time, and keeps the original', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    anaOffline($ana, $yesterday);

    visit("{$url}/attendance/corrections?status=offline")
        ->click('#mark-incorrect')
        ->waitForText('Esta marca es incorrecta')
        ->assertSee('Hora correcta')
        ->fill('note', 'La cámara la muestra entrando a las 9:20.')
        ->fill('#offline-correct-time', '9:20')
        ->click('button:has-text("Corregir marca")')
        ->waitForText('Marca corregida.')
        ->assertSee('Nada por verificar')
        ->assertNoJavaScriptErrors();

    $correction = AttendanceMark::query()->whereNotNull('corrects_mark_id')->sole();
    expect($correction->reason)->toBe('La cámara la muestra entrando a las 9:20.')
        ->and($correction->marked_at?->setTimezone('America/Mexico_City')->format('H:i'))->toBe('09:20');
});

it('lets RH leave only the marks with no flags and verify the selected ones together', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    $bob = EmployeeFactory::new()->create(['tenant_id' => $ana->tenant_id, 'work_center_id' => $ana->work_center_id, 'name' => 'Bob Díaz', 'job_title' => 'Almacenista']);
    $eva = EmployeeFactory::new()->create(['tenant_id' => $ana->tenant_id, 'work_center_id' => $ana->work_center_id, 'name' => 'Eva Ruiz', 'job_title' => 'Cajera']);
    anaOffline($ana, $yesterday, flags: [ReviewFlag::WideInterval]);
    anaOffline($bob, $yesterday);
    anaOffline($eva, $yesterday);

    // Two controls that say what they do apart: one shows fewer marks, the other chooses them to verify together.
    visit("{$url}/attendance/corrections?status=offline")
        ->assertSee('Elegir todas para verificarlas juntas')
        ->click('a:has-text("Ver solo las que no traen banderas")')
        ->waitForText('Bob Díaz')
        ->assertDontSee('Más de 4 h sin conexión')
        ->assertSee('Ver todas')
        ->click('button[aria-label="Elegir la marca de Bob Díaz"]')
        ->click('button[aria-label="Elegir la marca de Eva Ruiz"]')
        ->assertSee('2 marcas elegidas')
        ->click('button:has-text("Marcar 2 como correctas")')
        ->waitForText('Verificaste 2 marcas.')
        ->assertNoJavaScriptErrors();

    expect(MarkReview::query()->count())->toBe(2);
});

it('shows the deliveries that were not accepted with why, and no way to resolve them', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    OfflineDeliveries::accepted($ana, $yesterday->setTime(9, 0)->format('Y-m-d H:i'));
    OfflineDeliveries::rejected($ana, $yesterday->setTime(10, 0)->format('Y-m-d H:i'), OfflineRejection::WrongCenter);

    visitPage('attendance/corrections', "{$url}/attendance/corrections?status=not_accepted")
        ->assertSee('Sin conexión · no aceptada')
        ->assertSee('Marcó en un centro que no es el suyo')
        ->assertSee('Ana López')
        ->assertDontSee('Es incorrecta');
});

it('shows a viewer the marks made without a connection, without the boxes, the decision nor what the person wrote', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    anaOffline($ana, $yesterday);
    $this->actingAs(memberOf(Tenant::query()->where('slug', 'acme')->sole(), TenantRole::Viewer));

    visitPage('attendance/corrections', "{$url}/attendance/corrections?status=offline")
        ->assertSee('Sin conexión · por verificar')
        ->assertSee('Solo lectura')
        ->assertSee('Solo el dueño y RH verifican las marcas')
        ->assertDontSee('Elegir todas para verificarlas juntas')
        ->assertDontSee('Se me fue la señal en el túnel.')
        ->assertDontSee('como correctas');
});

it('lets RH choose only the marks with no flags: one with a flag is opened one by one', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    $bob = EmployeeFactory::new()->create(['tenant_id' => $ana->tenant_id, 'work_center_id' => $ana->work_center_id, 'name' => 'Bob Díaz', 'job_title' => 'Almacenista']);
    anaOffline($ana, $yesterday, flags: [ReviewFlag::WideInterval]);
    anaOffline($bob, $yesterday);

    visit("{$url}/attendance/corrections?status=offline")
        ->assertScript('() => document.querySelector(\'button[aria-label="No se puede elegir la marca de Ana López: trae banderas"]\').disabled', true)
        ->click('#offline-select-page')
        ->assertSee('1 marca elegida')
        ->assertSee('Marcar 1 como correcta')
        ->assertNoJavaScriptErrors();
});

it('does not show the whole page chosen when every mark on it has a flag', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    anaOffline($ana, $yesterday, flags: [ReviewFlag::WideInterval]);

    visit("{$url}/attendance/corrections?status=offline")
        ->assertSee('Más de 4 h sin conexión')
        ->assertScript('() => document.querySelector("#offline-select-page").getAttribute("aria-checked")', 'false')
        ->assertNoJavaScriptErrors();
});

it('puts what waits more than three days at the top, said in words', function (): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    $bob = EmployeeFactory::new()->create(['tenant_id' => $ana->tenant_id, 'work_center_id' => $ana->work_center_id, 'name' => 'Bob Díaz', 'job_title' => 'Almacenista']);
    CorrectionRequest::factory()->create([
        'tenant_id' => $ana->tenant_id, 'employee_id' => $bob->id, 'type' => MarkType::Start,
        'proposed_at' => $yesterday->setTime(10, 0)->utc(), 'created_at' => now()->subDay(),
    ]);
    forgottenStart($ana, $yesterday)->forceFill(['created_at' => now()->subDays(5)])->save();

    visit("{$url}/attendance/corrections")
        ->assertSee('5 días')
        ->assertSee('Más de 3 días')
        ->assertSee('1 día')
        ->assertSee('En espera')
        ->assertScript('() => [...document.querySelectorAll(\'ul[aria-label="Solicitudes"] > li strong\')].map((name) => name.textContent).join()', 'Ana López,Bob Díaz')
        ->assertNoJavaScriptErrors();
});

it('fits the queue and the request in view at 1024, 1350 and 2000 px: no row cut, no page scrolled sideways', function (string $status, int $width): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    $bob = EmployeeFactory::new()->create(['tenant_id' => $ana->tenant_id, 'work_center_id' => $ana->work_center_id, 'name' => 'Bob Díaz Hernández de la Garza', 'job_title' => 'Almacenista de turno nocturno']);
    forgottenStart($ana, $yesterday);
    CorrectionRequest::factory()->create([
        'tenant_id' => $ana->tenant_id, 'employee_id' => $bob->id, 'type' => MarkType::Start,
        'proposed_at' => $yesterday->setTime(10, 0)->utc(), 'reason' => 'El QR no cargaba.',
    ]);
    anaOffline($ana, $yesterday, flags: [ReviewFlag::NoPosition, ReviewFlag::DeclaredAdjusted]);
    anaOffline($bob, $yesterday);
    OfflineDeliveries::rejected($bob, $yesterday->setTime(10, 0)->format('Y-m-d H:i'), OfflineRejection::WrongCenter);

    $page = resizeTo(visit("{$url}/attendance/corrections?status={$status}")->assertSee('Bob Díaz Hernández de la Garza'), $width);

    $page->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript('() => [...document.querySelectorAll("main ul[aria-label] > li, main ul[aria-label] > li *, #correction-detail, #offline-mark-detail")].filter((box) => box.scrollWidth > box.clientWidth + 1 && getComputedStyle(box).overflowX !== "visible").length', 0)
        ->assertNoJavaScriptErrors();

    // From 1240 px the list and the one in view sit side by side; narrower, the list alone takes the width, in columns.
    if ($status !== 'not_accepted') {
        $page->assertScript($width >= 1240
            ? '() => { const list = document.querySelector("main ul[aria-label]").getBoundingClientRect(); const detail = document.querySelector("#correction-detail, #offline-mark-detail").getBoundingClientRect(); return list.right <= detail.left && detail.right <= document.querySelector("main").getBoundingClientRect().right; }'
            : '() => document.querySelector("#correction-detail, #offline-mark-detail").getClientRects().length === 0 && [...document.querySelectorAll("main [aria-hidden=true]")].some((head) => head.textContent.startsWith("Persona") && head.getClientRects().length > 0)', true);
    }
})->with(['pending', 'offline', 'not_accepted'])->with([1024, 1350, 2000]);

it('keeps a whole day with a mark that does not fit inside the page at the widths RH uses, in both themes', function (int $width, bool $dark): void {
    [$url, $ana, $yesterday] = correctionsPanel();
    wholeDay($ana, $yesterday, '06:58');
    $asked = CorrectionRequest::query()->where('employee_id', $ana->id)->value('id');

    $page = visitPage('attendance/corrections', "{$url}/attendance/corrections?request={$asked}", $dark)->assertSee('Ana pide corregir su');

    resizeTo($page, $width)
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript('() => [...document.querySelectorAll("#correction-detail, #correction-detail *")].filter((box) => box.clientWidth > 0 && box.scrollWidth > box.clientWidth + 1 && getComputedStyle(box).overflowX === "visible" && box.getBoundingClientRect().right > document.getElementById("correction-detail").getBoundingClientRect().right + 1).length', 0);
})->with([320, 375, 768, 1024, 1350, 2000])->with(['light' => false, 'dark' => true]);
