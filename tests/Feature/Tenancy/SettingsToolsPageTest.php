<?php

declare(strict_types=1);

use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Inertia\Testing\AssertableInertia as Assert;

it('lives at /admin/{company}/settings/tools', function (): void {
    expect(route('tenant.settings.tools', 'acme', absolute: false))->toBe('/admin/acme/settings/tools');
});

it('sends guests to the login', function (): void {
    Tenant::factory()->create(['slug' => 'acme']);

    $this->get(route('tenant.settings.tools', 'acme'))->assertRedirect(route('company.login', 'acme'));
});

it("shows the owner the index of each tool's settings", function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->actingAs(memberOf($tenant, TenantRole::Owner));

    $this->get(route('tenant.settings.tools', $tenant))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('tenancy/settings-tools'));
});

it('is closed to a role that may not manage the company', function (TenantRole $role): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->actingAs(memberOf($tenant, $role));

    $this->get(route('tenant.settings.tools', $tenant))->assertForbidden();
})->with([TenantRole::Hr, TenantRole::Viewer]);

it('answers 404 for a company the person does not belong to', function (): void {
    $mine = Tenant::factory()->create(['slug' => 'mine']);
    Tenant::factory()->create(['slug' => 'other']);
    $this->actingAs(memberOf($mine, TenantRole::Owner));

    $this->get(route('tenant.settings.tools', 'other'))->assertNotFound();
});
