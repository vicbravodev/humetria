<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Facades\Queue;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/**
 * Beto, who leads Ana and Caro in an office with Gastos on, with two requests waiting for him: Ana's advance, above the
 * policy, and Caro's reimbursement of a taxi whose invoice the SAT says was cancelled.
 *
 * @return array{url: string, boss: string, advance: ExpenseRequest, taxi: ExpenseRequest, taxiLine: ExpenseLine}
 */
function expensesTeamPortal(): array
{
    test()->travelTo('2026-11-03 18:00:00');
    Queue::fake();
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Autopartes Demo']);
    $office = WorkCenter::factory()->for($tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $office->id]);
    $boss = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Beto Ruiz', 'work_center_id' => $office->id]);
    $ana = Employee::factory()->reportingTo($boss)->create(['name' => 'Ana Solís', 'work_center_id' => $office->id]);
    $caro = Employee::factory()->reportingTo($boss)->create(['name' => 'Caro Luz', 'work_center_id' => $office->id]);
    $hotel = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hospedaje']);
    $taxis = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Transporte']);
    workIn($tenant);
    $advance = ExpenseRequest::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'approver_employee_id' => $boss->id, 'amount_cents' => 4_200_00, 'created_at' => '2026-11-02 18:00:00']);
    ExpenseLine::factory()->create(['tenant_id' => $tenant->id, 'request_id' => $advance->id, 'category_id' => $hotel->id, 'amount_cents' => 4_200_00, 'exceeds_policy' => true]);
    $taxi = ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => $tenant->id, 'employee_id' => $caro->id, 'approver_employee_id' => $boss->id, 'amount_cents' => 850_00, 'reason' => 'Taxi al aeropuerto', 'starts_on' => '2026-10-28', 'ends_on' => '2026-10-28']);
    $taxiLine = ExpenseLine::factory()->invoiced('6f0c6a40-1b7e-4b47-9a52-3d1e2f9a8c11')->create(['tenant_id' => $tenant->id, 'request_id' => $taxi->id, 'category_id' => $taxis->id, 'amount_cents' => 850_00, 'sat_status' => SatStatus::Cancelled]);

    return ['url' => '/me/acme/expenses/team', 'boss' => $boss->id, 'advance' => $advance, 'taxi' => $taxi, 'taxiLine' => $taxiLine];
}

it('shows a manager what waits for them, with its lines, what the SAT said and the invoice above a line', function (bool $dark, bool $mobile): void {
    $team = expensesTeamPortal();

    visitPage('expenses/portal-team', $team['url'], $dark, $mobile, enteringTo($team['boss'], 'Gastos de su equipo'))
        ->assertNotPresent('[data-sidebar="sidebar"]')
        ->assertSee('2 solicitudes esperan su respuesta')
        ->assertSeeIn('li:has-text("Ana Solís")', 'Anticipo · Visita a la planta de Monterrey')
        ->assertSeeIn('li:has-text("Ana Solís")', 'Nivel 1 de 1')
        ->assertSeeIn('li:has-text("Ana Solís")', 'Excede la política')
        ->assertSeeIn('li:has-text("Ana Solís")', 'Hospedaje $4,200.00')
        ->assertSeeIn('li:has-text("Caro Luz")', 'Reembolso · Taxi al aeropuerto')
        ->assertDontSeeIn('li:has-text("Caro Luz")', 'Excede la política')
        // Approving and rejecting fill the foot of the card, 52 px tall, side by side.
        ->assertScript("Math.round(document.querySelector('li > div.border-t > button').getBoundingClientRect().height)", 52)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        // The card opens all of the request: each line, what the SAT said, the invoice above it and its receipts.
        ->click('li:has-text("Caro Luz") > button')
        ->assertSeeIn('[role=dialog]', 'Taxi al aeropuerto')
        ->assertSeeIn('[role=dialog]', 'Cancelada en el SAT')
        ->assertSeeIn('[role=dialog]', "De una factura por \$10,403.20\u{A0}MXN")
        ->assertAttribute('[role=dialog] a[aria-label="Descargar Factura (XML)"]', 'href', "/me/acme/expenses/team/{$team['taxi']->id}/lines/{$team['taxiLine']->id}/file?kind=xml")
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('lets a manager approve one request and reject another with its reason', function (): void {
    $team = expensesTeamPortal();

    visitPage('expenses/portal-team', $team['url'], reach: enteringProvedTo($team['boss'], 'Gastos de su equipo'))
        ->click('li:has-text("Ana Solís") button:has-text("Aprobar")')
        ->assertSee('¿Aprobar la solicitud de Ana Solís?')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Solicitud aprobada.')
        ->assertDontSee('Visita a la planta de Monterrey')
        ->click('li:has-text("Caro Luz") button:has-text("Rechazar")')
        ->assertSee('Caro Luz leerá el motivo que usted escriba.')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('El campo motivo es obligatorio.')
        ->type('[role=dialog] textarea', 'La empresa no paga taxis al aeropuerto.')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Solicitud rechazada.')
        ->assertSee('No tiene solicitudes por responder.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect($team['advance']->refresh()->status->value)->toBe('awaiting_accounting')
        ->and($team['taxi']->refresh()->status->value)->toBe('rejected');
});

it('takes a manager from «Mis gastos» to what waits for them', function (): void {
    $team = expensesTeamPortal();

    visitPage('expenses/portal', '/me/acme/expenses', reach: enteringTo($team['boss'], 'Mis gastos'))
        ->assertSee('2 solicitudes esperan su respuesta.')
        ->click('Gastos de su equipo')
        ->assertPathEndsWith('/expenses/team')
        ->assertSee('Gastos de su equipo')
        ->assertNoJavaScriptErrors();
});

it('tells whoever has nothing to answer that nothing waits', function (bool $dark, bool $mobile): void {
    $team = expensesTeamPortal();
    ExpenseRequest::query()->update(['approver_employee_id' => Employee::factory()->create(['tenant_id' => $team['advance']->tenant_id])->id]);

    visitPage('expenses/portal-team', $team['url'], $dark, $mobile, enteringTo($team['boss'], 'No tiene solicitudes por responder.'))
        ->assertPresent('[data-slot="state-message"]')
        ->assertNotPresent('button:has-text("Rechazar")');
})->with($looks);
