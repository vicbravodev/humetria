<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;

/** RH's panel with Ana's last week: a full Monday in the zone with the code, a Tuesday with no end and out of the zone. */
function personPanel(TenantRole $role = TenantRole::Owner): string
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    TenantMembership::factory()->for($tenant)->for($user)->role($role)->create();
    test()->actingAs($user);
    $url = '/admin/acme';
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Centro de distribución']);
    $zone = AttendanceZone::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Zona almacén A']);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Abigail Ramos Vargas', 'job_title' => 'Auxiliar de almacén']);
    AttendanceSchedule::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'starts_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => null, 7 => null]]);
    $key = WorkerCredential::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id]);
    $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek();
    $mark = fn (MarkType $type, CarbonImmutable $at, array $with = []) => AttendanceMark::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'work_center_id' => $plant->id, 'type' => $type, 'marked_at' => $at->utc(),
        'method' => MarkMethod::QrAndGeofence, 'zone_id' => $zone->id, 'latitude' => '19.432791', 'longitude' => '-99.133377', 'accuracy_m' => 7.6, 'distance_m' => 11.25,
        'credential_id' => $key->id, ...$with,
    ]);
    $mark(MarkType::Start, $monday->setTime(7, 58));
    $mark(MarkType::End, $monday->setTime(16, 40));
    $mark(MarkType::Start, $monday->addDay()->setTime(8, 12), ['method' => MarkMethod::Qr, 'zone_id' => null, 'distance_m' => 230.4]);
    CorrectionRequest::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'type' => MarkType::End, 'proposed_at' => $monday->addDay()->setTime(16, 30)->utc(), 'reason' => 'Se me acabó la batería.']);

    // On the week that is filled: the page opens on the one going.
    return "{$url}/attendance/people/{$ana->id}?week={$monday->toDateString()}";
}

it('shows RH a person\'s week day by day, a day opened under its row with how each mark was taken', function (bool $dark, bool $mobile): void {
    $page = visitPage('attendance/person', personPanel(), $dark, $mobile)
        ->assertSee('Abigail Ramos Vargas')
        ->assertSee('Auxiliar de almacén · Centro de distribución')
        ->assertSee('Últimas semanas')
        ->assertSee('Sin salida')
        ->assertSee('Sábado y domingo')
        ->assertSee('Por resolver')
        ->assertDontSee('19.43');

    $page->click('[aria-label^="Abrir el lunes"]')
        ->assertSee('Leyó el código')
        ->assertSee('Dentro de Zona almacén A')
        ->assertSee('a 11 m del centro de la zona')
        ->assertSee('Su llave de acceso')
        ->assertSee('Corregir una marca')
        ->assertNoJavaScriptErrors();
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('says of a week that it went past the internal cap of the person\'s center, apart from what is left to resolve (criterio 2.3)', function (bool $dark, bool $mobile): void {
    $url = personPanel();
    $ana = App\Modules\Organization\Models\Employee::query()->where('name', 'Abigail Ramos Vargas')->sole();
    $wednesday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek()->addDays(2);
    // Ten hours on Wednesday: 2 h 42 min of overtime in the week, past a cap of 2.
    foreach ([[MarkType::Start, 7], [MarkType::End, 17]] as [$type, $hour]) {
        AttendanceMark::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id, 'type' => $type, 'marked_at' => $wednesday->setTime($hour, 0)->utc()]);
    }
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $ana->tenant_id, 'internal_overtime_cap_hours' => 2]);

    // On the week, beside its overtime; and on its line of the last weeks.
    visitPage('attendance/person', $url, $dark, $mobile)->assertSee('Pasó tu tope de 2 h')
        ->click('Últimas semanas')->assertSee('Falta 1 salida')->assertSee('Pasó tu tope de 2 h')->assertNoJavaScriptErrors();
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
]);

it('tells on its day where the authorization of its overtime stands, and lets RH decide it there with the queue\'s dialog (criterio 2.10)', function (bool $dark, bool $mobile): void {
    $url = personPanel();
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => Tenant::query()->sole()->id, 'overtime_requires_authorization' => true]);

    // Monday from 7:58 to 16:40: 42 min of overtime, waiting.
    visitPage('attendance/person', $url, $dark, $mobile)
        ->assertSee('Extra por autorizar')
        ->click('[aria-label^="Abrir el lunes"]')
        ->press('No autorizar')
        ->waitForText('No autorizar el extra')
        ->assertSee('Abigail Ramos Vargas · lunes')
        ->fill('#overtime-reason', 'No había pedido de trabajo.')
        ->press('No autorizar extra')
        ->waitForText('Extra no autorizado')
        ->assertSee('Motivo: No había pedido de trabajo.')
        ->assertNoJavaScriptErrors();
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

it('shows whoever only reads where the authorization of a day stands, never a way to decide it', function (): void {
    $url = personPanel(TenantRole::Viewer);
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => Tenant::query()->sole()->id, 'overtime_requires_authorization' => true]);

    visitPage('attendance/person', $url)
        ->assertSee('Extra por autorizar')
        ->click('[aria-label^="Abrir el lunes"]')
        ->assertDontSee('No autorizar')
        ->assertNoJavaScriptErrors();
});

it('says on its day that a correction waits, with the hours asked, from a phone to a computer', function (int $width): void {
    $page = resizeTo(visitPage('attendance/person', personPanel()), $width, 900)->assertSee('Corrección pendiente');

    $page->click('[aria-label^="Abrir el martes"]')
        ->assertSee('Corrección pendiente: pide 16:30')
        ->assertNoJavaScriptErrors()
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
})->with([375, 1350]);

it('keeps each day\'s start and end on one line beside the menu of a tablet, without squeezing them into a column', function (): void {
    $page = resizeTo(visitPage('attendance/person', personPanel()), 768, 1024)->assertSee('07:58 – 16:40');

    $page->assertScript('() => [...document.querySelectorAll("span")].filter((span) => /^\\d\\d:\\d\\d – (\\d\\d:\\d\\d|sin salida)$/.test(span.textContent)).every((span) => span.getBoundingClientRect().height < 2 * parseFloat(getComputedStyle(span).lineHeight))', true);
});

it('opens the last eight weeks, the person\'s requests and the schedule against what they do', function (): void {
    visitPage('attendance/person', personPanel())
        ->click('Últimas semanas')
        ->assertSee('Sus días')
        ->assertSee('Falta 1 salida')
        ->click('#person-tab-corrections')
        ->assertSee('Se me acabó la batería.')
        ->assertSee('Resolver en Correcciones')
        ->click('#person-tab-schedule')
        ->assertSee('Horario pactado contra lo que hace')
        ->assertSee('Entra 08:00 · 8 h')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('fits «Últimas semanas» without a side scroll, each week named in full', function (int $width): void {
    visit(personPanel())->resize($width, 900)
        ->click('Últimas semanas')
        ->assertSee('Cada barra es un día')
        ->assertScript('() => [...document.querySelectorAll(\'[data-slot="table-container"], [data-slot="table-cell"]\')].filter((box) => box.scrollWidth > box.clientWidth + 1).map((box) => `${box.dataset.slot} ${box.scrollWidth}>${box.clientWidth} ${box.textContent.slice(0, 30)}`).join(" | ")', '')
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
})->with(['320 px' => 320, '375 px' => 375, '768 px' => 768, '1024 px' => 1024, '1350 px' => 1350, '2000 px' => 2000]);

it('names apart, in each of the last eight weeks, the hours worked on a rest day (criterio 2.9)', function (): void {
    $url = personPanel();
    $ana = App\Modules\Organization\Models\Employee::query()->where('name', 'Abigail Ramos Vargas')->sole();
    $saturday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek()->addDays(5);
    foreach ([[MarkType::Start, $saturday->setTime(9, 0)], [MarkType::End, $saturday->setTime(13, 0)]] as [$type, $at]) {
        AttendanceMark::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id, 'type' => $type, 'marked_at' => $at->utc()]);
    }

    visitPage('attendance/person', $url)
        ->click('Últimas semanas')
        ->assertSee('Sus días')
        ->assertSee('4 h en descanso')
        ->assertNoJavaScriptErrors();
});

it('gives the text of each request the whole width of a phone, with its state and date above it', function (bool $dark): void {
    visitPage('attendance/person', personPanel(), $dark, true)
        ->click('#person-tab-corrections')
        ->assertSee('Se me acabó la batería.')
        ->assertScript('() => { const said = [...document.querySelectorAll("li span")].find((span) => span.textContent.includes("Se me acabó la batería.")); const row = said.closest("li").getBoundingClientRect(); const state = [...said.closest("li").querySelectorAll("[data-slot=badge]")][0].getBoundingClientRect(); return said.getBoundingClientRect().width >= row.width * 0.8 && state.bottom <= said.getBoundingClientRect().top; }', true);
})->with(['light' => [false], 'dark' => [true]]);

it('leaves Humi\'s bubble room at the end of the page, on a computer and a phone', function (bool $mobile): void {
    $page = visitPage('attendance/person', personPanel(), false, $mobile)->click('#person-tab-schedule')->assertSee('Acuerdo del registro');

    ($mobile ? $page : resizeTo($page, 1350, 700))->assertScript(humiLeavesTheEndClear(), true);
})->with(['computer' => [false], 'phone' => [true]]);

it('fits the week without a side scroll', function (int $width): void {
    visit(personPanel())->resize($width, 900)
        ->assertSee('Abigail Ramos Vargas')
        ->click('[aria-label^="Abrir el martes"]')
        ->assertSee('Fuera de la zona')
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript('() => [...document.querySelectorAll(\'[data-slot="table-container"]\')].every((box) => box.scrollWidth <= box.clientWidth)', true);
})->with(['320 px' => 320, '1024 px' => 1024, '1350 px' => 1350, '2000 px' => 2000]);

it('shows whoever manages the registro where a mark was taken, on a map, and writes the look to the audit trail', function (): void {
    visitPage('attendance/person', personPanel())
        ->click('[aria-label^="Abrir el lunes"]')
        ->click('button:has-text("Ver en el mapa") >> nth=0')
        ->waitForText('El círculo es Zona almacén A')
        ->assertSee('queda en la bitácora')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(App\Models\AuditEntry::query()->where('event', 'attendance.location_viewed')->count())->toBe(1);
});

it('lets RH choose where else a person marks, in a sheet beside the schedule, and leaves their own center out of the search (criterio 4.2)', function (bool $dark, bool $mobile): void {
    $url = personPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    WorkCenter::factory()->for($tenant)->create(['name' => 'Oficinas Tijuana']);

    visitPage('attendance/person', $url, $dark, $mobile)
        ->click('#person-tab-schedule')
        ->assertSee('También marca en')
        ->assertSee('Solo marca en Centro de distribución, su centro.')
        ->click('Elegir centros')
        ->click('#person-centers-search')
        ->waitForText('Oficinas Tijuana')
        ->assertMissing('[role="option"]:has-text("Centro de distribución")')
        ->click('[role="option"]:has-text("Oficinas Tijuana")')
        ->assertSee('Centros donde también marca (1 de 3)')
        ->click('Guardar centros')
        ->waitForText('Abigail Ramos Vargas ya puede marcar en 1 centro además de Centro de distribución.')
        ->assertSee('Además de Centro de distribución, puede marcar en 1 centro.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with(['light, desktop' => [false, false], 'dark, phone' => [true, true]]);

it('says on which center a mark was taken on a visit, in the day under its row (criterio 6.1)', function (): void {
    $url = personPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    workIn($tenant);
    $offices = WorkCenter::factory()->for($tenant)->create(['name' => 'Oficinas Tijuana']);
    $first = AttendanceMark::query()->orderBy('marked_at')->firstOrFail();
    $wednesday = CarbonImmutable::parse($first->marked_at)->setTimezone('America/Mexico_City')->addDays(2)->setTime(9, 5);
    AttendanceMark::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $first->employee_id, 'work_center_id' => $first->work_center_id, 'type' => MarkType::Start,
        'marked_at' => $wednesday->utc(), 'method' => MarkMethod::QrAndGeofence, 'visit_center_id' => $offices->id, 'zone_id' => null,
    ]);

    visitPage('attendance/person', $url)
        ->click('[aria-label^="Abrir el miércoles"]')
        ->assertSee('De visita en Oficinas Tijuana')
        ->assertNoJavaScriptErrors();
});

/** Ana back at work on Monday evening after closing her day, with what she wrote: the page's URL for `$role`. */
function personPanelWithReturn(TenantRole $role = TenantRole::Owner): string
{
    $url = personPanel($role);
    $first = AttendanceMark::query()->orderBy('marked_at')->firstOrFail();
    $monday = CarbonImmutable::parse($first->marked_at)->setTimezone('America/Mexico_City');
    foreach ([[MarkType::Start, 19, 'Volví a cerrar el inventario del almacén.'], [MarkType::End, 21, null]] as [$type, $hour, $reason]) {
        AttendanceMark::factory()->create([
            'tenant_id' => $first->tenant_id, 'employee_id' => $first->employee_id, 'work_center_id' => $first->work_center_id, 'type' => $type,
            'marked_at' => $monday->setTime($hour, 0)->utc(), 'method' => MarkMethod::QrAndGeofence, 'return_reason' => $reason,
        ]);
    }

    return $url;
}

it('says on its day that the person returned to work after closing it, and why to whoever manages the registro (criterio 5.2)', function (bool $dark, bool $mobile): void {
    visitPage('attendance/person', personPanelWithReturn(), $dark, $mobile)
        ->click('[aria-label^="Abrir el lunes"]')
        ->assertSee('Regresó a trabajar')
        ->assertSee('Volví a cerrar el inventario del almacén.')
        ->assertNoJavaScriptErrors();
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('says to whoever only reads that the person returned to work, never why (criterio 5.2)', function (): void {
    visitPage('attendance/person', personPanelWithReturn(TenantRole::Viewer))
        ->click('[aria-label^="Abrir el lunes"]')
        ->assertSee('Regresó a trabajar')
        ->assertDontSee('Volví a cerrar')
        ->assertNoJavaScriptErrors();
});

it('draws the start agreed of a day begun on a visit where it falls at the base\'s clock, and says it at the visited center (criterio 2.6)', function (bool $dark): void {
    $url = personPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    workIn($tenant);
    $offices = WorkCenter::factory()->for($tenant)->create(['name' => 'Oficinas Tijuana', 'timezone' => 'America/Tijuana']);
    $first = AttendanceMark::query()->orderBy('marked_at')->firstOrFail();
    // 08:00 of Tijuana is 10:00 (or 09:00 in its summer) in Mexico City: the person started on time there.
    $wednesday = CarbonImmutable::parse($first->marked_at)->setTimezone('America/Mexico_City')->addDays(2)->startOfDay();
    $due = CarbonImmutable::parse($wednesday->toDateString(), 'America/Tijuana')->setTime(8, 0);
    AttendanceMark::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $first->employee_id, 'work_center_id' => $first->work_center_id, 'type' => MarkType::Start,
        'marked_at' => $due->utc(), 'method' => MarkMethod::QrAndGeofence, 'visit_center_id' => $offices->id, 'zone_id' => null,
    ]);

    visitPage('attendance/person', $url, $dark)
        ->assertSee('Entra 08:00 en Oficinas Tijuana')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with(['light' => false, 'dark' => true]);

/** Abigail, of the panel's company. */
function abigail(): App\Modules\Organization\Models\Employee
{
    return App\Modules\Organization\Models\Employee::query()->where('name', 'Abigail Ramos Vargas')->sole();
}

describe('the badge for the center\'s tablet (criterio 5.5)', function (): void {
    it('issues a badge from «Cómo marca» and shows it once to print: the QR and the code in groups of four, hidden from the recording', function (bool $dark, bool $mobile): void {
        $page = visitPage('attendance/person', personPanel(), $dark, $mobile)
            ->click('#person-tab-schedule')
            ->assertSee('Cómo marca')
            ->assertSee('Sin gafete para la tableta del centro.')
            ->click('Emitir gafete')
            ->waitForText('¿Emitir el gafete de Abigail Ramos Vargas?')
            ->assertSee('Entrégalo en mano')
            ->click('[role="alertdialog"] button[type="submit"], [role="dialog"] button[type="submit"]')
            ->waitForText('Gafete de Abigail Ramos Vargas listo')
            ->assertSee('el código no se vuelve a mostrar')
            ->assertPresent('[role="dialog"] img[alt="Código QR del gafete"]')
            ->assertScript('() => { const code = document.querySelector(\'[role="dialog"] [data-slot="badge-code"]\'); return /^[0-9A-Z]{4}-[0-9A-Z]{4}-[0-9A-Z]{4}$/.test(code.textContent) && code.closest(".ph-mask") !== null && code.closest(".ph-no-capture") !== null; }', true)
            // The sheet to print waits apart, hidden on screen: on paper it goes alone.
            ->assertScript('() => { const sheet = document.querySelector("[data-badge-sheet]"); return sheet !== null && getComputedStyle(sheet).display === "none" && sheet.classList.contains("ph-no-capture") && sheet.textContent.includes("Abigail Ramos Vargas") && sheet.textContent.includes("Centro de distribución"); }', true)
            // Paper speaks to nobody in particular (#244): the sheet does not tutear, the dialog on screen does.
            ->assertScript('() => { const text = document.querySelector("[data-badge-sheet]").textContent.replace(/\s+/g, " "); return text.includes("Recortar por la línea punteada.") && text.includes("Se entrega en mano: la primera vez que lo use, la persona elige su PIN en la tableta, y quien lo tenga antes podría elegirlo. Si se pierde, se repone desde su página: este deja de servir al instante.") && !/Recorta |Entrégalo|repónlo/.test(text); }', true)
            ->assertSee('Imprimir gafete')
            ->assertScript(settled(), true)
            // The card and the buttons fit inside the dialog, also on a phone: nothing cut at its right edge.
            ->assertScript('() => { const dialog = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return [...document.querySelectorAll(\'[role="dialog"] .ph-no-capture, [data-slot="dialog-footer"] button\')].every((box) => box.getBoundingClientRect().right <= dialog.right - 20); }', true);
        $code = str_replace('-', '', (string) $page->script('() => document.querySelector(\'[role="dialog"] [data-slot="badge-code"]\').textContent'));
        expect(WorkerBadge::hashCode($code))->toBe(WorkerBadge::query()->sole()->code_hash);
        accessible($page, 1);

        $page->click('Listo')
            ->assertMissing('[data-badge-sheet]')
            ->assertSee('Tiene gafete desde el')
            ->assertSee('Aún no elige su PIN')
            ->assertDontSee($code)
            ->assertNoJavaScriptErrors()
            ->assertScript(cspViolations(), '[]');
    })->with(['light, desktop' => [false, false], 'dark, phone' => [true, true]]);

    it('clears the PIN, reissues the badge and revokes it, each saying first what follows', function (): void {
        $url = personPanel();
        WorkerBadge::factory()->withPin()->create(['tenant_id' => abigail()->tenant_id, 'employee_id' => abigail()->id]);

        $page = visitPage('attendance/person', $url)
            ->click('#person-tab-schedule')
            ->assertSee('Ya eligió su PIN.')
            ->click('Borrar su PIN')
            ->waitForText('¿Borrar el PIN de Abigail Ramos Vargas?')
            ->assertSee('elige uno nuevo la próxima vez que use su gafete')
            ->click('[role="alertdialog"] button[type="submit"], [role="dialog"] button[type="submit"]')
            ->waitForText('elige un PIN nuevo la próxima vez que use su gafete.')
            ->assertSee('Aún no elige su PIN')
            ->click('Reponer gafete')
            ->waitForText('¿Reponer el gafete de Abigail Ramos Vargas?')
            ->assertSee('El gafete anterior deja de servir al instante')
            ->click('[role="alertdialog"] button[type="submit"], [role="dialog"] button[type="submit"]')
            ->waitForText('Gafete de Abigail Ramos Vargas listo')
            ->click('Listo')
            ->click('Revocar gafete')
            ->waitForText('¿Revocar el gafete de Abigail Ramos Vargas?')
            ->assertSee('ya no podrá marcar en la tableta del centro')
            ->click('[role="alertdialog"] button[type="submit"], [role="dialog"] button[type="submit"]')
            ->waitForText('El gafete de Abigail Ramos Vargas ya no sirve.')
            ->assertSee('Sin gafete para la tableta del centro.')
            ->assertNoJavaScriptErrors()
            ->assertScript(cspViolations(), '[]')
            ->assertScript(settled(), true);
        accessible($page, 1);

        expect(WorkerBadge::query()->whereNull('revoked_at')->count())->toBe(0);
    });

    it('shows whoever only reads how the person marks, never a way to issue, reissue or clear the badge', function (): void {
        $url = personPanel(TenantRole::Viewer);
        WorkerBadge::factory()->withPin()->create(['tenant_id' => abigail()->tenant_id, 'employee_id' => abigail()->id, 'locked_until' => now()->addMinutes(10)]);

        visitPage('attendance/person', $url)
            ->click('#person-tab-schedule')
            ->assertSee('Tiene gafete desde el')
            ->assertSee('por cinco PIN equivocados seguidos')
            ->assertDontSee('Emitir gafete')
            ->assertDontSee('Reponer gafete')
            ->assertDontSee('Borrar su PIN')
            ->assertDontSee('Revocar gafete')
            ->assertNoJavaScriptErrors();
    });

    it('offers no badge to a person who left', function (): void {
        $url = personPanel();
        abigail()->forceFill(['deactivated_at' => now(), 'terminated_on' => now()->toDateString()])->save();

        visitPage('attendance/person', $url)
            ->click('#person-tab-schedule')
            ->assertSee('Cómo marca')
            ->assertDontSee('Emitir gafete')
            ->assertNoJavaScriptErrors();
    });

    it('says a mark at the center\'s tablet was signed with the badge, the agreement and the week too, never the badge (criterio 6.1)', function (): void {
        $url = personPanel();
        $ana = abigail();
        $badge = WorkerBadge::factory()->withPin()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id]);
        $kiosk = KioskDevice::factory()->create(['tenant_id' => $ana->tenant_id, 'work_center_id' => $ana->work_center_id, 'may_punch' => true]);
        $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek();
        AttendanceMark::factory()->create([
            'tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id, 'type' => MarkType::Start,
            'marked_at' => $monday->addDays(2)->setTime(8, 1)->utc(), 'method' => MarkMethod::KioskBadge, 'credential_id' => null, 'badge_id' => $badge->id,
            'kiosk_id' => $kiosk->id, 'zone_id' => null, 'latitude' => null, 'longitude' => null, 'accuracy_m' => null, 'distance_m' => null,
        ]);
        App\Modules\Attendance\Models\AgreementAcceptance::query()->create(['tenant_id' => $ana->tenant_id, 'agreement_id' => resolve(App\Modules\Attendance\Support\CurrentAgreement::class)->get()->id, 'employee_id' => $ana->id, 'badge_id' => $badge->id, 'accepted_at' => now()]);
        App\Modules\Attendance\Models\WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'week_start' => $monday->toDateString(), 'credential_id' => null, 'badge_id' => $badge->id]);

        visitPage('attendance/person', $url)
            ->assertSee('con gafete y PIN en la tableta del centro')
            ->click('[aria-label^="Abrir el miércoles"]')
            ->assertSee('Tableta del centro')
            ->assertSee('Su gafete y su PIN')
            ->click('#person-tab-schedule')
            ->assertSee('con su gafete y su PIN en la tableta del centro')
            ->assertNoJavaScriptErrors();
    });
});

it('links RH to the acta of the agreement and of the week\'s answer, each a link a finger reaches on a phone', function (bool $dark): void {
    $url = personPanel();
    $ana = App\Modules\Organization\Models\Employee::query()->where('name', 'Abigail Ramos Vargas')->sole();
    $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek()->toDateString();
    $agreement = App\Modules\Signatures\Models\Signature::factory()->create(['tenant_id' => $ana->tenant_id, 'signer_employee_id' => $ana->id, 'kind' => 'attendance.agreement', 'reference' => '1', 'title' => 'Acuerdo de registro de jornada, versión 1', 'verification_code' => 'ACUERDO00001']);
    resolve(App\Modules\Attendance\Actions\AcceptAgreement::class)->handle($ana->id, null, resolve(App\Modules\Attendance\Support\CurrentAgreement::class)->get()->version, signatureId: $agreement->id);
    $answer = App\Modules\Signatures\Models\Signature::factory()->create(['tenant_id' => $ana->tenant_id, 'signer_employee_id' => $ana->id, 'kind' => 'attendance.week', 'reference' => $monday, 'title' => "Confirmación de la semana del {$monday}", 'stroke' => null, 'verification_code' => 'SEMANA000001']);
    App\Modules\Attendance\Models\WeeklyConfirmation::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'week_start' => $monday, 'status' => App\Modules\Attendance\Enums\WeekStatus::Confirmed, 'confirmed_at' => now(), 'digest' => str_repeat('a', 64), 'signature_id' => $answer->id]);

    visitPage('attendance/person', $url, $dark, mobile: true)
        ->assertPresent('a[href*="'.$answer->id.'"]')
        ->click('#person-tab-schedule')
        ->assertPresent('a[href*="'.$agreement->id.'"]')
        ->assertScript(smallTouchTargets(), '')
        ->assertNoJavaScriptErrors();
})->with(['light' => [false], 'dark' => [true]]);
