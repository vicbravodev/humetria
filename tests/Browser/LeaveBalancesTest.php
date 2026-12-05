<?php

declare(strict_types=1);

use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveSetting;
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
 * RH's list of balances on Wednesday 4 November 2026: Ana has a period, Caro has no start date.
 */
function leaveBalancesPanel(): string
{
    test()->travelTo('2026-11-04 18:00:00');
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    LeaveSetting::factory()->create(['tenant_id' => $tenant->id, 'tracking_since' => '2025-01-01']);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Solís', 'hired_on' => '2024-03-15']);
    EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'name' => 'Caro Luz', 'hired_on' => null]);
    LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'years_of_service' => 2, 'anniversary_on' => '2026-03-15', 'statutory_days' => 14]);

    return "{$url}/vacations/balances";
}

it('shows RH the days of everybody and what is missing to grant them', function (bool $dark, bool $mobile): void {
    visitPage('leave/balances', leaveBalancesPanel().'?tab=all', $dark, $mobile)
        ->assertSee('Saldos')
        ->assertSee('Ana Solís')
        ->assertSee('14 días')
        ->assertSee('Capturar la fecha')
        ->assertSee('15 mar 2027')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('opens on what asks for action and moves to everybody', function (): void {
    visitPage('leave/balances', leaveBalancesPanel())
        ->assertSee('Caro Luz')
        ->assertDontSee('Ana Solís')
        ->click('nav[aria-label="Qué revisar de los saldos"] a:has-text("Todos")')
        ->assertSee('Ana Solís')
        ->assertNoJavaScriptErrors();
});

it('sends the statement to the people RH ticks, from a bar that appears only then', function (): void {
    visitPage('leave/balances', leaveBalancesPanel().'?tab=all')
        ->assertDontSee('Quitar selección')
        ->click('input[type=checkbox][aria-label="Elegir a Ana Solís"], button[aria-label="Elegir a Ana Solís"]')
        ->assertSee('1 seleccionada')
        ->press('Enviar a su portal')
        ->assertSee('enlace')
        ->assertNoJavaScriptErrors();
});

it('says a name that is not in the tab is in everybody, and offers to go there', function (): void {
    // The full name: «Ana» alone also matches a random Mariana or Juliana the factories create in that tab.
    visitPage('leave/balances', leaveBalancesPanel().'?tab=missing&q='.rawurlencode('Ana Solís'))
        ->assertSee('No está en esta pestaña')
        ->assertSee('1 persona coincide en Todos')
        ->click('Ver en Todos')
        ->assertSee('Ana Solís')
        ->assertNoJavaScriptErrors();
});

it('offers the statement to whoever has one to confirm, and nothing to send to whoever has a key and nothing pending', function (bool $pending): void {
    $url = leaveBalancesPanel();
    $ana = App\Modules\Organization\Models\Employee::query()->where('name', 'Ana Solís')->sole();
    App\Modules\WorkerAccess\Models\WorkerCredential::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id]);

    if ($pending) {
        $period = LeaveEntitlement::query()->where('employee_id', $ana->id)->sole();
        App\Modules\Leave\Models\LeaveStatement::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'leave_entitlement_id' => $period->id, 'acknowledged_at' => null]);
    }

    $page = visitPage('leave/balances', $url.'?tab=all')
        ->click('button[aria-label="Acciones de Ana Solís"]')
        ->assertSee('Ajustar días')
        ->assertDontSee('Invitar al portal');

    $pending ? $page->assertSee('Enviar constancia') : $page->assertDontSee('Enviar constancia');
})->with([true, false]);
