<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Queue;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

it('opens the Gastos panel on its empty state', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('expenses/index', "{$url}/expenses", $dark, $mobile)
        ->assertSee('Gastos')
        ->assertSee('Aún no hay solicitudes')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('shows what was approved and proven in the month, where, and line by line', function (bool $dark, bool $mobile): void {
    // Friday 20 November 2026: Ana's hotel of the 10th, reimbursed and accepted.
    $this->travelTo('2026-11-20 18:00:00');
    Queue::fake();
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    workIn($tenant);
    $ana = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Solís']);
    $hotel = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hospedaje']);
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'amount_cents' => 4_200_50, 'created_at' => '2026-11-10 18:00:00']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $tenant->id, 'request_id' => $request->id, 'category_id' => $hotel->id, 'amount_cents' => 4_200_50, 'status' => LineStatus::Accepted]);

    visitPage('expenses/index', "{$url}/expenses", $dark, $mobile)
        ->assertSee('Aprobado')
        ->assertSee('Comprobado')
        ->assertSee('$4,200.50')
        ->assertSee('Anticipos hoy')
        ->assertSee('Dónde se comprobó más')
        ->assertSee('Ana Solís')
        ->assertSee('Hospedaje')
        ->assertSee('Exportar CSV')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);
