<?php

declare(strict_types=1);

use App\Modules\Leave\Enums\EntryKind;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveEntry;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveStartDateReview;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Leave\Models\LeaveTermination;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Organization\EmployeeFactory;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/**
 * The record of Ana on Wednesday 4 November 2026: a period with a ledger, an approved request and a statement without
 * acknowledgment; with a termination to settle when she left.
 *
 * @return array{url: string, tenant: Tenant, ana: Employee}
 */
function leaveEmployeePanel(bool $left = false): array
{
    test()->travelTo('2026-11-04 18:00:00');
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    LeaveSetting::factory()->create(['tenant_id' => $tenant->id, 'tracking_since' => '2025-01-01']);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Solís', 'hired_on' => '2024-03-15']);
    $period = LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'years_of_service' => 2, 'anniversary_on' => '2026-03-15', 'statutory_days' => 14]);
    LeaveEntry::factory()->of($period)->taken(2)->create();
    LeaveRequest::factory()->approved()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-08', 'working_days' => 2]);
    LeaveStatement::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'leave_entitlement_id' => $period->id, 'acknowledged_at' => null]);
    LeaveEntry::factory()->of($period)->create(['kind' => EntryKind::Adjustment, 'days' => 1, 'note' => 'Día por antigüedad', 'recorded_by' => auth()->id()]);

    if ($left) {
        $ana->update(['deactivated_at' => '2026-10-30 18:00:00']);
        LeaveTermination::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'terminated_on' => '2026-10-30', 'pending_days' => 13, 'proportional_days' => 5.5]);
    }

    return ['url' => "{$url}/vacations/employees/{$ana->id}", 'tenant' => $tenant, 'ana' => $ana];
}

it('shows RH the record of a person: periods, ledger, requests and statements', function (bool $dark, bool $mobile): void {
    visitPage('leave/employee', leaveEmployeePanel()['url'], $dark, $mobile)
        ->assertSee('Ana Solís')
        ->assertSee('Periodo 2026')
        ->assertSee('13 de 14 días disponibles')
        ->assertSee('Otorgado')
        ->assertSee('Constancia 2026 · sin acuse')
        ->assertSee('Enviar para acuse')
        ->assertSee('Día por antigüedad')
        ->assertSee('Saldo')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]')
        ->click('[role=tab]:has-text("Constancias")')
        ->assertSee('Constancia del periodo 2026')
        ->assertSee('Sin acuse')
        ->click('[role=tab]:has-text("Solicitudes")')
        ->assertSee('2 días laborables')
        ->assertNoJavaScriptErrors();
})->with($looks);

// The parts of the record are a tablist (CountTabs with views): the arrows move along it and open the part they reach,
// Home and End go to its ends, and only the open tab is in the tab order.
it('moves along the parts of the record with the arrows', function (): void {
    visitPage('leave/employee', leaveEmployeePanel()['url'])
        ->click('[role=tab]:has-text("Movimientos")')
        ->keys('[role=tab]:has-text("Movimientos")', 'ArrowRight')
        ->assertScript('() => document.activeElement.textContent.startsWith("Solicitudes") && document.activeElement.getAttribute("aria-selected") === "true"', true)
        ->assertSee('2 días laborables')
        ->keys('[role=tab]:has-text("Solicitudes")', 'End')
        ->assertScript('() => document.activeElement.textContent.startsWith("Periodos")', true)
        ->keys('[role=tab]:has-text("Periodos")', 'ArrowRight')
        ->assertScript('() => document.activeElement.textContent.startsWith("Movimientos")', true)
        ->assertScript('() => [...document.querySelectorAll("[role=tab]")].filter((tab) => tab.tabIndex === 0).length', 1)
        ->assertScript('() => document.getElementById(document.querySelector("[role=tab][aria-selected=true]").getAttribute("aria-controls")).getAttribute("role")', 'tabpanel');
});

// The percentage inside a large arch is a KPI figure: text-kpi (32/40), like the figures other pages put in it.
it('writes the percentage inside the arch of the period as a KPI figure', function (): void {
    visitPage('leave/employee', leaveEmployeePanel()['url'])
        ->assertScript('() => { const figure = getComputedStyle(document.querySelector("[data-slot=arc-meter] span")); return `${figure.fontSize}/${figure.lineHeight} ${figure.fontWeight}`; }', '32px/40px 600');
});

it('shows what a person who left is owed, in days', function (bool $dark, bool $mobile): void {
    visitPage('leave/employee', leaveEmployeePanel(left: true)['url'], $dark, $mobile)
        ->assertSee('Baja')
        ->assertSee('Vacaciones al terminar la relación')
        ->assertDontSee('Días al terminar la relación')
        ->assertSee('Solo los días de vacaciones que se le deben. El finiquito completo (salario, aguinaldo, prima vacacional en pesos y, si aplica, la liquidación) lo calcula tu nómina.')
        ->assertSee('Por finiquitar')
        ->assertSee('18.5 en total')
        ->assertSee('Marcar vacaciones como pagadas')
        ->click('button:has-text("Marcar vacaciones como pagadas")')
        ->assertSee('¿Marcar como pagadas las vacaciones de esta persona?')
        ->assertSee('Sí, marcar como pagadas')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('lets RH adjust a period and see it in the ledger', function (): void {
    $record = leaveEmployeePanel();

    visitPage('leave/employee', $record['url'])
        ->click('button[aria-label="Más acciones del expediente"]')
        ->click('[role=menuitem]:has-text("Ajustar días")')
        ->type('#adjust-days', '2')
        ->type('#adjust-note', 'Antigüedad reconocida')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Ajuste registrado.')
        ->assertSee('Antigüedad reconocida')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(LeaveEntry::query()->where('note', 'Antigüedad reconocida')->count())->toBe(1);
});

it('says why an adjustment cannot be saved', function (): void {
    visitPage('leave/employee', leaveEmployeePanel()['url'])
        ->click('button[aria-label="Más acciones del expediente"]')
        ->click('[role=menuitem]:has-text("Ajustar días")')
        ->type('#adjust-days', '2')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('nota')
        ->assertNoJavaScriptErrors();
});

it('lets RH settle the days of a person who left', function (): void {
    $record = leaveEmployeePanel(left: true);

    visitPage('leave/employee', $record['url'])
        ->press('Marcar vacaciones como pagadas')
        ->click('[role=dialog] button:has-text("Sí, marcar como pagadas")')
        ->assertSee('Vacaciones marcadas como pagadas.')
        ->assertSee('Finiquitado el')
        ->assertDontSee('Marcar vacaciones como pagadas')
        ->assertNoJavaScriptErrors();

    expect(LeaveTermination::query()->whereNotNull('settled_at')->count())->toBe(1);
});

it('does not offer a viewer to adjust or settle', function (): void {
    $record = leaveEmployeePanel(left: true);
    test()->actingAs(memberOf($record['tenant'], App\Modules\Tenancy\Enums\TenantRole::Viewer));

    visitPage('leave/employee', $record['url'])
        ->assertSee('Periodo 2026')
        ->assertDontSee('Ajustar días')
        ->assertDontSee('Registrar ausencia')
        ->assertDontSee('Marcar vacaciones como pagadas');
});

it('lets RH record an absence for the person from their own record', function (): void {
    $record = leaveEmployeePanel();

    visitPage('leave/employee', $record['url'])
        ->press('Registrar ausencia')
        ->assertSee('Ana Solís')
        ->click('#record-starts-on')
        ->click('[data-state="open"] [data-day="2026-11-02"] button')
        ->assertScript(calendarClosed(), true)
        ->click('#record-ends-on')
        ->click('[data-state="open"] [data-day="2026-11-03"] button')
        ->click('#record-approve')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Solicitud registrada y aprobada a nombre de Ana Solís.')
        ->assertNoJavaScriptErrors();

    expect(LeaveRequest::query()->where('employee_id', $record['ana']->id)->where('starts_on', '2026-11-02')->sole()->status->value)->toBe('approved');
});

it('says a person with no start date has no period, with the way to capture it', function (): void {
    $record = leaveEmployeePanel();
    $caro = EmployeeFactory::new()->create(['tenant_id' => $record['tenant']->id, 'name' => 'Caro Luz', 'hired_on' => null]);

    visitPage('leave/employee', str_replace($record['ana']->id, $caro->id, $record['url']))
        ->assertSee('Falta su fecha de ingreso')
        ->assertSee('Capturar la fecha')
        ->assertNoJavaScriptErrors();
});

// An empty part of the record gives its next step to whoever manages (EmptyState.md, «La acción»): a person with no
// period yet goes to load the initial balances, and one with no request yet to «Registrar ausencia»; a viewer only reads.
it('gives RH the way on from an empty record, and only reading to a viewer', function (bool $viewer): void {
    $record = leaveEmployeePanel();
    $caro = EmployeeFactory::new()->create(['tenant_id' => $record['tenant']->id, 'name' => 'Caro Luz', 'hired_on' => '2026-06-01']);

    if ($viewer) {
        test()->actingAs(memberOf($record['tenant'], App\Modules\Tenancy\Enums\TenantRole::Viewer));
    }

    $page = visitPage('leave/employee', str_replace($record['ana']->id, $caro->id, $record['url']))
        ->assertSee('Aún no tiene periodos')
        ->click('[role=tab]:has-text("Solicitudes")')
        ->assertSee('Sin solicitudes');

    if ($viewer) {
        $page->assertDontSee('Cargar saldos iniciales')->assertDontSee('Registrar ausencia');

        return;
    }

    $page->assertSee('Cargar saldos iniciales')
        ->assertCount('[role=tabpanel] button:has-text("Registrar ausencia")', 1)
        ->click('[role=tabpanel] button:has-text("Registrar ausencia")')
        ->assertSee('Registrar a nombre de alguien')
        ->assertNoJavaScriptErrors();
})->with(['RH' => [false], 'viewer' => [true]]);

// Capturing the start date is for whoever manages: a viewer reads why there is no period, without the button.
it('does not offer a viewer to capture a missing start date', function (): void {
    $record = leaveEmployeePanel();
    $caro = EmployeeFactory::new()->create(['tenant_id' => $record['tenant']->id, 'name' => 'Caro Luz', 'hired_on' => null]);
    test()->actingAs(memberOf($record['tenant'], App\Modules\Tenancy\Enums\TenantRole::Viewer));

    visitPage('leave/employee', str_replace($record['ana']->id, $caro->id, $record['url']))
        ->assertSee('Falta su fecha de ingreso')
        ->assertDontSee('Capturar la fecha')
        ->assertNoJavaScriptErrors();
});

it('asks RH to confirm a corrected hire date, says what it does to each period and confirms it', function (bool $dark, bool $mobile): void {
    $panel = leaveEmployeePanel();
    // Her period of 15 March 2026 is her second year; RH then moved her hire date a year back: it is her third.
    $panel['ana']->update(['hired_on' => '2023-03-15']);
    LeaveStartDateReview::factory()->create(['tenant_id' => $panel['tenant']->id, 'employee_id' => $panel['ana']->id, 'start_on' => '2023-03-15']);

    visitPage('leave/employee', $panel['url'], $dark, $mobile)
        ->assertSee('Fecha de ingreso corregida')
        ->assertSee('Por confirmar')
        ->assertSee('Aniversario del 15 de marzo de 2026')
        ->assertSee('año 3')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]')
        ->click('Confirmar fecha')
        ->assertSee('pasa del año 2 al 3 y suma 2 días')
        ->click('Confirmar y reacomodar')
        ->assertSee('Fecha confirmada: reacomodamos 1 periodo.')
        ->assertDontSee('Por confirmar')
        ->assertNoJavaScriptErrors();
})->with($looks);

it('says when the first statement comes and what is loaded as an opening balance', function (bool $dark, bool $mobile): void {
    $record = leaveEmployeePanel();
    LeaveSetting::query()->update(['tracking_since' => '2026-10-01']);
    $caro = EmployeeFactory::new()->create(['tenant_id' => $record['tenant']->id, 'name' => 'Caro Luz', 'hired_on' => '2024-09-15']);

    visitPage('leave/employee', str_replace($record['ana']->id, $caro->id, $record['url']), $dark, $mobile)
        ->assertSee('Su primer periodo y su constancia salen el 15 sep 2027.')
        ->assertSee('se cargan como saldo inicial')
        ->assertNoJavaScriptErrors();
})->with($looks);
