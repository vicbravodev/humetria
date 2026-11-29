<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\SaveCategory;
use App\Modules\Expenses\Actions\SaveProject;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Support\ExpenseDefaults;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

mutates(SaveCategory::class);
mutates(SaveProject::class);
mutates(ExpenseDefaults::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['slug' => 'acme']));
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

it('lives under the Gastos of the company and opens on the categories, in use first, a page at a time', function (): void {
    expect(route('tenant.expenses.catalogs.show', $this->tenant, absolute: false))->toBe('/admin/acme/expenses/catalogs');
    ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Viáticos', 'sat_prefixes' => ['9010']]);
    ExpenseCategory::factory()->archived()->create(['tenant_id' => $this->tenant->id, 'name' => 'Antigua']);
    ExpenseCategory::factory()->create(['name' => 'De otra empresa']);
    ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id]);

    $props = $this->actingAs($this->hr)->get(route('tenant.expenses.catalogs.show', $this->tenant))->assertOk()
        ->assertInertia(fn ($page) => $page->component('expenses/catalogs'))->inertiaProps();

    expect($props['tab'])->toBe('categories')
        ->and($props['counts'])->toBe(['categories' => 1, 'projects' => 1])
        ->and($props['categories']['data'])->toHaveCount(2)
        ->and($props['categories']['data'][0])->toMatchArray(['name' => 'Viáticos', 'satPrefixes' => ['9010'], 'archived' => false])
        ->and($props['categories']['data'][1])->toMatchArray(['name' => 'Antigua', 'archived' => true]);
});

it('lists the projects of the company on their tab', function (): void {
    ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Cliente Norte']);
    ExpenseProject::factory()->create(['name' => 'De otra empresa']);

    $props = $this->actingAs($this->hr)->get(route('tenant.expenses.catalogs.show', [$this->tenant, 'tab' => 'projects']))->assertOk()->inertiaProps();

    expect($props['tab'])->toBe('projects')
        ->and(collect($props['projects']['data'])->pluck('name')->all())->toBe(['Cliente Norte']);
});

it('adds and changes a category with the SAT prefixes that suggest it', function (): void {
    $this->actingAs($this->hr)->post(route('tenant.expenses.categories.store', $this->tenant), ['name' => ' Papelería ', 'sat_prefixes' => '4412, 1411 ,4412'])
        ->assertSessionHasNoErrors();
    $category = ExpenseCategory::query()->sole();

    expect($category->name)->toBe('Papelería')->and($category->sat_prefixes)->toBe(['4412', '1411']);

    $this->put(route('tenant.expenses.categories.update', [$this->tenant, $category->id]), ['name' => 'Oficina', 'sat_prefixes' => ''])
        ->assertSessionHasNoErrors();

    expect($category->refresh()->name)->toBe('Oficina')->and($category->sat_prefixes)->toBe([]);
});

it('refuses a SAT prefix that is not two to eight digits', function (string $prefixes): void {
    $this->actingAs($this->hr)->post(route('tenant.expenses.categories.store', $this->tenant), ['name' => 'Papelería', 'sat_prefixes' => $prefixes])
        ->assertSessionHasErrors('sat_prefixes');

    expect(ExpenseCategory::query()->count())->toBe(0);
})->with(['letters' => ['44AB'], 'one digit' => ['4'], 'nine digits' => ['441211001']]);

it('refuses a category name already in use, and takes the name of an archived one', function (): void {
    ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje']);
    ExpenseCategory::factory()->archived()->create(['tenant_id' => $this->tenant->id, 'name' => 'Comidas']);
    $this->actingAs($this->hr);

    $this->post(route('tenant.expenses.categories.store', $this->tenant), ['name' => 'Hospedaje'])->assertSessionHasErrors('name');
    $this->post(route('tenant.expenses.categories.store', $this->tenant), ['name' => 'Comidas'])->assertSessionHasNoErrors();

    expect(ExpenseCategory::query()->where('name', 'Comidas')->count())->toBe(2);
});

it('answers 422, never 500, when the same name goes in between the check and the save', function (string $route, string $model): void {
    // Another request inserts the same name right after this one checked it was free.
    $model::creating(function ($record) use ($model): void {
        DB::table((new $model)->getTable())->insert(['id' => (string) Str::uuid(), 'tenant_id' => $record->tenant_id, 'name' => $record->name, 'created_at' => now(), 'updated_at' => now()]);
    });

    $this->actingAs($this->hr)->post(route($route, $this->tenant), ['name' => 'Cliente Norte'])->assertSessionHasErrors('name');

    // The database still answers after the refusal: only the savepoint of the save failed. (Here the competing row is
    // inside that same savepoint, so it goes with it.)
    expect($model::query()->count())->toBe(0);
})->with([
    'a category' => ['tenant.expenses.categories.store', ExpenseCategory::class],
    'a project' => ['tenant.expenses.projects.store', ExpenseProject::class],
]);

it('archives a category instead of deleting it, so the lines that used it keep it', function (): void {
    $category = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->actingAs($this->hr)->post(route('tenant.expenses.categories.archive', [$this->tenant, $category->id]))->assertSessionHasNoErrors();

    expect($category->refresh()->archived_at)->not->toBeNull()
        ->and(ExpenseCategory::query()->count())->toBe(1)
        ->and(collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => Str::startsWith((string) $route->getName(), ['tenant.expenses.categories.', 'tenant.expenses.projects.']) && in_array('DELETE', $route->methods(), true))->all())->toBe([]);
});

it('adds, renames and archives a project, refusing a name already in use', function (): void {
    $this->actingAs($this->hr)->post(route('tenant.expenses.projects.store', $this->tenant), ['name' => 'Cliente Norte'])->assertSessionHasNoErrors();
    $project = ExpenseProject::query()->sole();

    $this->post(route('tenant.expenses.projects.store', $this->tenant), ['name' => 'Cliente Norte'])->assertSessionHasErrors('name');
    $this->put(route('tenant.expenses.projects.update', [$this->tenant, $project->id]), ['name' => 'Cliente Sur'])->assertSessionHasNoErrors();
    $this->post(route('tenant.expenses.projects.archive', [$this->tenant, $project->id]))->assertSessionHasNoErrors();

    expect($project->refresh()->name)->toBe('Cliente Sur')->and($project->archived_at)->not->toBeNull();
});

it('refuses to change an archived category or project', function (): void {
    $category = ExpenseCategory::factory()->archived()->create(['tenant_id' => $this->tenant->id]);
    $project = ExpenseProject::factory()->archived()->create(['tenant_id' => $this->tenant->id]);
    $this->actingAs($this->hr);

    $this->put(route('tenant.expenses.categories.update', [$this->tenant, $category->id]), ['name' => 'Otra'])->assertSessionHasErrors('name');
    $this->put(route('tenant.expenses.projects.update', [$this->tenant, $project->id]), ['name' => 'Otro'])->assertSessionHasErrors('name');
});

it('keeps the catalogs for whoever manages Gastos', function (TenantRole $role): void {
    $category = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje']);
    $project = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Norte']);
    $this->actingAs(memberOf($this->tenant, $role));

    $this->get(route('tenant.expenses.catalogs.show', $this->tenant))->assertForbidden();
    $this->post(route('tenant.expenses.categories.store', $this->tenant), ['name' => 'Nueva'])->assertForbidden();
    $this->put(route('tenant.expenses.categories.update', [$this->tenant, $category->id]), ['name' => 'Otra'])->assertForbidden();
    $this->post(route('tenant.expenses.categories.archive', [$this->tenant, $category->id]))->assertForbidden();
    $this->post(route('tenant.expenses.projects.store', $this->tenant), ['name' => 'Nuevo'])->assertForbidden();
    $this->put(route('tenant.expenses.projects.update', [$this->tenant, $project->id]), ['name' => 'Otro'])->assertForbidden();
    $this->post(route('tenant.expenses.projects.archive', [$this->tenant, $project->id]))->assertForbidden();

    expect(ExpenseCategory::query()->pluck('name')->all())->toBe(['Hospedaje'])
        ->and($category->refresh()->archived_at)->toBeNull()
        ->and(ExpenseProject::query()->pluck('name')->all())->toBe(['Norte']);
})->with(['viewer' => [TenantRole::Viewer], 'accounting' => [TenantRole::Accounting]]);
