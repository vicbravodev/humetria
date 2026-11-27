<?php

declare(strict_types=1);

use App\Modules\Expenses\Models\ExpenseApproverOverride;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/** The company of the signed-in owner, worked in; returns the address of its Gastos. */
function expensesBrowserCompany(): array
{
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);

    return [$tenant, "{$url}/expenses"];
}

it('shows the rules of Gastos with their defaults', function (bool $dark, bool $mobile): void {
    [, $url] = expensesBrowserCompany();

    visitPage('expenses/settings', "{$url}/settings", $dark, $mobile)
        ->assertSee('Ajustes')
        ->assertSee('Niveles de aprobación')
        ->assertSee('Guardar reglas')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('lists the centers with Gastos on or off and who approves for a person', function (): void {
    [$tenant, $url] = expensesBrowserCompany();
    $office = WorkCenter::factory()->for($tenant)->create(['name' => 'Oficinas Monterrey']);
    WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Apodaca']);
    ExpenseCenter::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $office->id]);
    ExpenseApproverOverride::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Asesora'])->id,
        'approver_employee_id' => Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Beto Regional'])->id,
    ]);

    visitPage('expenses/settings', "{$url}/settings?tab=centers")
        ->assertSee('Oficinas Monterrey')
        ->assertSee('Activo')
        ->assertSee('Planta Apodaca')
        ->assertSee('Apagado')
        ->assertNoJavaScriptErrors();

    visitPage('expenses/settings', "{$url}/settings?tab=approvers")
        ->assertSee('Ana Asesora')
        ->assertSee('Beto Regional')
        ->assertNoJavaScriptErrors();
});

it('shows the categories and the projects of the company', function (bool $dark, bool $mobile): void {
    [$tenant, $url] = expensesBrowserCompany();
    ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hospedaje', 'sat_prefixes' => ['9011']]);
    ExpenseProject::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Cliente Norte']);

    visitPage('expenses/catalogs', "{$url}/catalogs", $dark, $mobile)
        ->assertSee('Catálogos')
        ->assertSee('Hospedaje')
        ->assertSee('9011')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('shows the projects tab, and says what to do when there are no categories yet', function (): void {
    [$tenant, $url] = expensesBrowserCompany();
    ExpenseProject::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Cliente Norte']);

    visitPage('expenses/catalogs', "{$url}/catalogs?tab=projects")
        ->assertSee('Cliente Norte')
        ->assertNoJavaScriptErrors();

    visitPage('expenses/catalogs', "{$url}/catalogs")
        ->assertSee('Aún no hay categorías')
        ->assertNoJavaScriptErrors();
});

it('changes who approves for a person without letting the person change, and takes the exception away', function (): void {
    [$tenant, $url] = expensesBrowserCompany();
    $person = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Asesora']);
    ExpenseApproverOverride::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $person->id,
        'approver_employee_id' => Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Beto Regional'])->id,
    ]);

    visitPage('expenses/settings', "{$url}/settings?tab=approvers")
        ->press('Cambiar')
        ->assertSee('Cambiar el aprobador')
        ->assertScript('() => document.querySelector("#approver-employee") === null', true)
        ->assertValue('[role=dialog] input[name=employee_id]', $person->id)
        ->assertSee('Ana Asesora')
        ->assertNoJavaScriptErrors();

    visitPage('expenses/settings', "{$url}/settings?tab=approvers")
        ->press('Quitar')
        ->assertSee('Todos siguen su organigrama')
        ->assertNoJavaScriptErrors();

    expect(ExpenseApproverOverride::query()->count())->toBe(0);
});
