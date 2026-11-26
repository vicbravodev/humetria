<?php

declare(strict_types=1);

use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/** A company whose plan gives it only `$modules`, from today. */
function expensesCompanyWith(array $modules): Tenant
{
    $tenant = Tenant::factory()->create();
    resolve(CompanyModules::class)->syncPlan($tenant->id, $modules, CarbonImmutable::now(config('app.display_timezone')));

    return $tenant;
}

it('puts Gastos in Integral in every version of the catalog, and in the Enterprise of v1, and in no other plan', function (): void {
    foreach (config('billing.versions') as $version => $catalog) {
        foreach ($catalog['plans'] as $plan => $terms) {
            $expected = in_array($plan, ['integral', 'enterprise'], true);

            expect(in_array('expenses', $terms['modules'], true))->toBe($expected, "{$version}.{$plan}");
        }
    }

    expect(config('billing.versions.v1.plans.enterprise.modules'))->toContain('expenses');
});

it('answers 404 to the Gastos panel of a company that does not have the module', function (): void {
    $tenant = expensesCompanyWith(['attendance']);

    $this->actingAs(ownerOf($tenant))->get(route('tenant.expenses.index', $tenant))->assertNotFound();
});

it('opens the Gastos panel of a company that has the module', function (): void {
    $tenant = expensesCompanyWith(['expenses']);

    $this->actingAs(ownerOf($tenant))->get(route('tenant.expenses.index', $tenant))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('expenses/index'));
});
