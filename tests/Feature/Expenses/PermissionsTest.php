<?php

declare(strict_types=1);

use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Enums\TenantType;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantModule;
use App\Modules\Tenancy\Support\PermissionCatalog;
use App\Modules\Tenancy\Support\RoutePermissions;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

it('gives each role the expenses permissions of the spec', function (TenantRole $role, bool $view, bool $manage, bool $approve): void {
    $tenant = Tenant::factory()->create();
    $this->actingAs(memberOf($tenant, $role));
    workIn($tenant);

    expect(Gate::allows('view-expenses'))->toBe($view)
        ->and(Gate::allows('manage-expenses'))->toBe($manage)
        ->and(Gate::allows('approve-expenses-accounting'))->toBe($approve);
})->with([
    'owner' => [TenantRole::Owner, true, true, true],
    'hr' => [TenantRole::Hr, true, true, false],
    'viewer' => [TenantRole::Viewer, true, false, false],
    'accounting' => [TenantRole::Accounting, true, false, true],
    'committee' => [TenantRole::Committee, false, false, false],
    'complaints' => [TenantRole::Complaints, false, false, false],
]);

it('makes Contabilidad a template that only views expenses and approves them as accounting', function (): void {
    $template = Role::query()->where('name', 'accounting')->whereNull('tenant_id')->sole();

    expect($template->permissions->pluck('name')->sort()->values()->all())->toBe(['approve-expenses-accounting', 'view-expenses'])
        ->and(TenantRole::Accounting->label())->toBe('Contabilidad')
        ->and(TenantType::Company->allows(TenantRole::Accounting))->toBeTrue()
        ->and(TenantType::Union->allows(TenantRole::Accounting))->toBeFalse();
});

it('lets whoever may view expenses open the overview, and keeps everything else of Gastos for whoever manages it', function (TenantRole $role, int $status): void {
    $tenant = Tenant::factory()->create();

    $this->actingAs(memberOf($tenant, $role))->get(route('tenant.expenses.index', $tenant))->assertStatus($status);

    expect(RoutePermissions::for('tenant.expenses.index'))->toBe('view-expenses')
        ->and(RoutePermissions::for('tenant.expenses.settings.show'))->toBe('manage-expenses');
})->with([
    'viewer' => [TenantRole::Viewer, 200],
    'accounting' => [TenantRole::Accounting, 200],
    'committee' => [TenantRole::Committee, 403],
]);

it('lands a person of Contabilidad on Gastos, the one page they may open', function (): void {
    $tenant = Tenant::factory()->create();

    $this->actingAs(memberOf($tenant, TenantRole::Accounting))->get(route('tenant.dashboard', $tenant))
        ->assertRedirect(route('tenant.expenses.index', $tenant));
});

it('turns the Gastos permissions off, saying why, in a company whose plan lacks it', function (): void {
    $tenant = Tenant::factory()->create();
    TenantModule::factory()->for($tenant)->create(['module' => 'expenses', 'source' => 'revoke', 'reason' => 'Prueba']);

    foreach (['view-expenses', 'manage-expenses', 'approve-expenses-accounting'] as $name) {
        $permission = PermissionCatalog::find($name);

        expect($permission)->not->toBeNull()
            ->and(PermissionCatalog::unavailableReason($tenant, $permission))->toBe('Tu plan no incluye Gastos.');
    }
});

it('tells the sidebar who may open Gastos, who may change it and who approves as accounting', function (TenantRole $role, bool $view, bool $manage, bool $approve): void {
    $tenant = Tenant::factory()->create();

    $this->actingAs(memberOf($tenant, $role))->get(route('tenant.expenses.index', $tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tenant.can.view_expenses', $view)
            ->where('tenant.can.manage_expenses', $manage)
            ->where('tenant.can.approve_expenses', $approve));
})->with([
    'owner' => [TenantRole::Owner, true, true, true],
    'hr' => [TenantRole::Hr, true, true, false],
    'viewer' => [TenantRole::Viewer, true, false, false],
    'accounting' => [TenantRole::Accounting, true, false, true],
]);

it('takes the approving away in a read-only company, which changes nothing', function (): void {
    $tenant = Tenant::factory()->readOnly()->create();

    $this->actingAs(memberOf($tenant, TenantRole::Accounting))->get(route('tenant.expenses.index', $tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tenant.can.view_expenses', true)
            ->where('tenant.can.approve_expenses', false));
});

it('keeps undoing a decision of accounting for whoever approves as accounting (C-29)', function (string $route): void {
    expect(RoutePermissions::for($route))->toBe('approve-expenses-accounting');
})->with(['tenant.expenses.requests.undo-paid', 'tenant.expenses.requests.undo-returned', 'tenant.expenses.lines.undo', 'tenant.expenses.requests.undo-release', 'tenant.expenses.requests.undo-reject']);
