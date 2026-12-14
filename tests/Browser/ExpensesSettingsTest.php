<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseApproverOverride;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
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
        ->assertSee('Aprobación')
        ->assertSee('Anticipos')
        ->assertSee('Niveles de aprobación')
        ->assertSee('Así quedaría')
        ->assertSee('Sin cambios por guardar.')
        ->assertSee('Guardar cambios')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('turns off the notices of the caps of the LISR, which are on by default, and saves it', function (): void {
    [$tenant, $url] = expensesBrowserCompany();

    visitPage('expenses/settings', "{$url}/settings")
        ->assertSee('Contabilidad')
        ->assertSee('Topes de la ley del ISR')
        ->assertAttribute('[role=switch][aria-labelledby=isr_cap_warnings]', 'aria-checked', 'true')
        ->click('[role=switch][aria-labelledby=isr_cap_warnings]')
        ->assertSee('Cambiaste «Topes de la ley del ISR».')
        ->press('Guardar cambios')
        ->waitForText('Ajustes guardados.')
        ->assertNoJavaScriptErrors();

    expect(ExpenseSetting::query()->where('tenant_id', $tenant->id)->firstOrFail()->isr_cap_warnings)->toBeFalse();
});

// C-29: accounting may undo its decisions without limit until the company sets one (lienzo AjDeshacer).
it('sets how long accounting has to undo a decision, without limit by default, and saves it', function (): void {
    [$tenant, $url] = expensesBrowserCompany();

    visitPage('expenses/settings', "{$url}/settings")
        ->assertSee('Plazo para deshacer una decisión')
        ->assertSee('Sin límite')
        ->assertMissing('#undo_days')
        ->click('Hasta')
        ->assertValue('#undo_days', '5')
        ->assertSee('Cambiaste «Plazo para deshacer una decisión».')
        ->click('button[aria-label="Subir días hábiles para deshacer"]')
        ->assertValue('#undo_days', '6')
        ->press('Guardar cambios')
        ->waitForText('Ajustes guardados.')
        ->assertNoJavaScriptErrors();

    expect(ExpenseSetting::query()->where('tenant_id', $tenant->id)->firstOrFail()->undo_days)->toBe(6);
});

it('keeps the last card whole above the save bar at the bottom, and the bar inside the column of the form', function (int $width): void {
    [, $url] = expensesBrowserCompany();

    $page = resizeTo(visitPage('expenses/settings', "{$url}/settings", true), $width)
        ->click('[role=switch][aria-labelledby=isr_cap_warnings]')
        ->assertSee('Cambiaste «Topes de la ley del ISR».')
        ->assertScript('() => { window.scrollTo(0, 1e6); document.querySelectorAll("main, [data-slot=sidebar-inset]").forEach((box) => box.scrollTo(0, 1e6)); return true; }', true)
        ->assertScript(settled(), true);

    // The bar floats over the form: with the scroll at its end the last card ends above it, its description whole.
    $page->assertScript(eventually('() => document.querySelector("section[aria-label=Contabilidad]").getBoundingClientRect().bottom <= document.querySelector("[data-test=save-bar]").closest("div.sticky").getBoundingClientRect().top'), true)
        // As wide as the column of the settings, not over «Así quedaría».
        ->assertScript(eventually('() => { const bar = document.querySelector("[data-test=save-bar]").closest("div.sticky").getBoundingClientRect(); const column = document.querySelector("section[aria-label=Contabilidad]").parentElement.getBoundingClientRect(); return bar.left >= column.left - 0.5 && bar.right <= column.right + 0.5; }'), true)
        ->assertNoJavaScriptErrors();
})->with([375, 1350]);

it('shows the way of a request as the rules move, says what changed and saves it', function (): void {
    [$tenant, $url] = expensesBrowserCompany();

    $page = visitPage('expenses/settings', "{$url}/settings")
        ->assertSee('Solicitud: Cualquier monto')
        ->click('button[aria-label="Subir niveles de aprobación"]')
        ->assertValue('#approval_levels', '2')
        ->assertSee('Cambiaste «Niveles de aprobación».')
        ->type('#threshold', '10000')
        ->assertSee('Solicitud: Hasta $10,000.00')
        ->assertSee('Solicitud: Más de $10,000.00')
        ->assertSee('Tercer nivel')
        ->assertSee('Cambiaste 2 ajustes.')
        ->click('button[aria-label="Bajar plazo para contestar"]')
        ->assertSee('Si alguien no contesta en 2 días hábiles')
        ->click('[role=switch][aria-labelledby=block_open_advances]')
        ->press('Descartar')
        ->assertValue('#approval_levels', '1')
        ->assertSee('Sin cambios por guardar.')
        ->click('button[aria-label="Subir niveles de aprobación"]')
        ->click('[role=switch][aria-labelledby=block_open_advances]')
        ->press('Guardar cambios')
        ->waitForText('Ajustes guardados.')
        ->assertSee('Sin cambios por guardar.')
        ->assertNoJavaScriptErrors();

    $setting = ExpenseSetting::query()->where('tenant_id', $tenant->id)->firstOrFail();
    expect($setting->approval_levels)->toBe(2)
        ->and($setting->block_open_advances)->toBeTrue()
        ->and($setting->threshold_cents)->toBeNull();

    $page->click('button[aria-label="Bajar niveles de aprobación"]')
        ->click('button[aria-label="Bajar niveles de aprobación"]')
        ->assertValue('#approval_levels', '1')
        ->type('#threshold', '1.005')
        ->press('Guardar cambios')
        ->waitForText('como 5,000 o 5,000.50')
        ->assertNoJavaScriptErrors();
});

it('takes the threshold written as pesos, shows it so once left and saves it in cents', function (): void {
    [$tenant, $url] = expensesBrowserCompany();

    visitPage('expenses/settings', "{$url}/settings")
        ->type('#threshold', '10,000.5')
        ->click('#approval_levels')
        ->assertValue('#threshold', '10,000.50')
        // The amount sits at the right of its field, as amounts do.
        ->assertScript("getComputedStyle(document.querySelector('#threshold')).textAlign", 'right')
        ->assertSee('Solicitud: Hasta $10,000.50')
        ->click('#threshold')
        ->assertValue('#threshold', '10,000.5')
        ->click('#approval_levels')
        ->press('Guardar cambios')
        ->waitForText('Ajustes guardados.')
        ->assertValue('#threshold', '10,000.50')
        ->assertNoJavaScriptErrors();

    expect(ExpenseSetting::query()->where('tenant_id', $tenant->id)->firstOrFail()->threshold_cents)->toBe(1_000_050);
});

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

    // One switch per center, its state in words beside it: no badge and no button.
    visitPage('expenses/settings', "{$url}/settings?tab=centers")
        ->assertSee('Oficinas Monterrey')
        ->assertSee('Activo')
        ->assertSee('Planta Apodaca')
        ->assertSee('Apagado')
        ->assertAttribute('[role=switch][aria-label="Gastos en Oficinas Monterrey"]', 'aria-checked', 'true')
        ->assertAttribute('[role=switch][aria-label="Gastos en Planta Apodaca"]', 'aria-checked', 'false')
        ->assertDontSee('Desactivar')
        ->assertNoJavaScriptErrors();

    // Like the rules: the title of the section outside its card, a row per person with who approves and its actions.
    visitPage('expenses/settings', "{$url}/settings?tab=approvers")
        ->assertPresent('section[aria-label="Aprobadores por persona"] > header h2')
        ->assertSee('Ana Asesora')
        ->assertSee('Beto Regional')
        ->assertPresent('li:has-text("Ana Asesora") button:has-text("Cambiar")')
        ->assertNoJavaScriptErrors();
});

it('turns Gastos on and off with the switch of each center', function (): void {
    [$tenant, $url] = expensesBrowserCompany();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Apodaca']);

    visitPage('expenses/settings', "{$url}/settings?tab=centers")
        ->click('[role=switch][aria-label="Gastos en Planta Apodaca"]')
        ->waitForText('Gastos activo en el centro.')
        ->assertAttribute('[role=switch][aria-label="Gastos en Planta Apodaca"]', 'aria-checked', 'true')
        ->click('[role=switch][aria-label="Gastos en Planta Apodaca"]')
        ->waitForText('Gastos apagado en el centro.')
        ->assertAttribute('[role=switch][aria-label="Gastos en Planta Apodaca"]', 'aria-checked', 'false')
        ->assertNoJavaScriptErrors();

    expect(ExpenseCenter::query()->where('work_center_id', $plant->id)->exists())->toBeFalse();
});

it('keeps on a center with requests still open, says how many and opens them in Solicitudes', function (bool $dark, bool $mobile): void {
    [$tenant, $url] = expensesBrowserCompany();
    $office = WorkCenter::factory()->for($tenant)->create(['name' => 'Oficinas Monterrey']);
    ExpenseCenter::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $office->id]);
    $ana = Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $office->id, 'name' => 'Ana Asesora']);
    ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id]);
    ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $tenant->id]);

    visitPage('expenses/settings', "{$url}/settings?tab=centers", $dark, $mobile)
        ->assertSee('No se puede apagar: 1 solicitud abierta.')
        ->assertScript('() => document.querySelector(\'[role=switch][aria-label="Gastos en Oficinas Monterrey"]\').disabled', true)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]')
        ->click('Ver solicitudes')
        ->waitForText('Ana Asesora')
        ->assertSee('Oficinas Monterrey')
        ->assertQueryStringHas('center', $office->id)
        // In «Abiertas»: what keeps the center on, and nothing closed.
        ->assertQueryStringHas('tab', 'open')
        ->assertNoJavaScriptErrors();

    expect(ExpenseCenter::query()->count())->toBe(1);
})->with($looks);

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

it('shows the policies with whom they go to and their caps', function (bool $dark, bool $mobile): void {
    [$tenant, $url] = expensesBrowserCompany();
    $lodging = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hospedaje']);
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $tenant->id, 'name' => 'General', 'no_invoice_cap_cents' => 30_000]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $tenant->id, 'policy_id' => $policy->id, 'category_id' => $lodging->id, 'max_cents' => 150_000]);

    $page = visitPage('expenses/policies', "{$url}/policies", $dark, $mobile)
        ->assertSee('Políticas')
        ->assertSee('Toda la empresa')
        ->assertSee('Hospedaje $1,500.00')
        ->assertSee('$300.00')
        // Like the policies of Vacaciones, the way to add one is beside the title.
        ->assertPresent('main header button:has-text("Nueva política")')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    // On a phone the row stacks: each amount says what it caps, as the header does on a desktop.
    if ($mobile) {
        $page->assertSee('Sin factura (MXN): $300.00');
    }
})->with($looks);

it('reads the amount without an invoice of each policy to the right, 24 px from the edge', function (): void {
    [$tenant, $url] = expensesBrowserCompany();
    ExpensePolicy::factory()->create(['tenant_id' => $tenant->id, 'name' => 'General', 'no_invoice_cap_cents' => 30_000]);

    resizeTo(visitPage('expenses/policies', "{$url}/policies"), 1350)
        ->assertScript(amountColumnAligned(), true);
});

it('deletes the policy of a staff group after asking, and offers no delete for the general one alone', function (): void {
    [$tenant, $url] = expensesBrowserCompany();
    ExpensePolicy::factory()->create(['tenant_id' => $tenant->id, 'name' => 'General']);

    visitPage('expenses/policies', "{$url}/policies")
        ->assertSee('General')
        ->assertDontSee('Borrar')
        ->assertNoJavaScriptErrors();

    ExpensePolicy::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Sindicato', 'scope' => 'staff_group', 'staff_group' => 'unionized']);

    visitPage('expenses/policies', "{$url}/policies")
        ->click('tr:has-text("Sindicato") button:has-text("Borrar")')
        ->assertSee('¿Borrar la política «Sindicato»?')
        ->assertSee('Su gente sigue la política de toda la empresa desde ahora.')
        // Behind the dialog the page is blurred, not only darkened.
        ->assertScript('() => getComputedStyle(document.querySelector("[data-slot=dialog-overlay]")).backdropFilter', 'blur(4px)')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Política borrada.')
        // On a desktop the toast stays clear of the table and its amounts.
        ->assertScript(toastClearOf('main table'), true)
        ->assertNoJavaScriptErrors();

    expect(ExpensePolicy::query()->pluck('name')->all())->toBe(['General']);
});

it('opens a new policy with a cap per category, and says what to do when there are none', function (): void {
    [$tenant, $url] = expensesBrowserCompany();

    visitPage('expenses/policies', "{$url}/policies")
        ->assertSee('Aún no hay políticas')
        ->assertNoJavaScriptErrors();

    ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hospedaje']);

    visitPage('expenses/policies', "{$url}/policies")
        ->press('Nueva política')
        ->assertSee('Tope por partida')
        // Behind the sheet the page is blurred, not only darkened.
        ->assertScript('() => getComputedStyle(document.querySelector("[data-slot=sheet-overlay]")).backdropFilter', 'blur(4px)')
        ->assertDontSee('(pesos)')
        ->assertSee('Hospedaje')
        ->assertNoJavaScriptErrors();
});

// C-17: besides the cap of each expense without invoice, one for all a request adds up without invoice.
it('sets the cap without invoice per request with the amount control, in pesos and MXN', function (bool $dark, bool $mobile): void {
    [$tenant, $url] = expensesBrowserCompany();
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $tenant->id, 'name' => 'General', 'no_invoice_cap_cents' => 500_00]);

    visitPage('expenses/policies', "{$url}/policies", $dark, $mobile)
        ->press('Cambiar')
        ->assertSee('Tope sin factura por gasto')
        ->assertSee('Tope sin factura por solicitud')
        ->assertSee('Lo más que suman los gastos sin factura de una solicitud.')
        ->assertValue('#policy-no-invoice', '500.00')
        ->assertSeeIn('[data-slot=input-group]:has(#policy-no-invoice-request)', 'MXN')
        ->type('#policy-no-invoice-request', '2000')
        ->press('Guardar')
        ->waitForText('Política guardada')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect($policy->refresh()->no_invoice_request_cap_cents)->toBe(2_000_00);
})->with($looks);

it('turns off accepting a receipt over its cap up to the cap with a switch that says what it does', function (): void {
    [$tenant, $url] = expensesBrowserCompany();
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $tenant->id, 'name' => 'General']);

    visitPage('expenses/policies', "{$url}/policies")
        ->press('Cambiar')
        ->assertSee('Al pasar el tope, permitir aceptar hasta el tope')
        ->assertSee('la diferencia la cubre la persona')
        ->assertAttribute('[role=switch][aria-labelledby=policy-accept-up-to-cap]', 'aria-checked', 'true')
        ->click('[role=switch][aria-labelledby=policy-accept-up-to-cap]')
        ->assertAttribute('[role=switch][aria-labelledby=policy-accept-up-to-cap]', 'aria-checked', 'false')
        ->press('Guardar')
        ->waitForText('Política guardada')
        ->assertNoJavaScriptErrors();

    expect($policy->refresh()->accept_up_to_cap)->toBeFalse();
});
