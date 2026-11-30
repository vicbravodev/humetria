<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Http\Controllers\CompanyBrandController;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

mutates(CompanyBrandController::class);

/*
 * «Configuración › Marca» (decision of 2026-11-29): the owner gives the company its logo and its accent, with the same rules
 * and actions as the superadmin's console. Basic brand in every plan, for a company and for a union.
 */

beforeEach(function (): void {
    Storage::fake('public');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar']);
    $this->owner = ownerOf($this->tenant);
});

it('lives at /admin/{company}/brand', function (): void {
    expect(route('tenant.brand.edit', 'acme', absolute: false))->toBe('/admin/acme/brand')
        ->and(route('tenant.brand.logos.update', 'acme', absolute: false))->toBe('/admin/acme/brand/logos')
        ->and(route('tenant.brand.logo.destroy', 'acme', absolute: false))->toBe('/admin/acme/brand/logo')
        ->and(route('tenant.brand.logo-dark.destroy', 'acme', absolute: false))->toBe('/admin/acme/brand/logo-dark')
        ->and(route('tenant.brand.color.update', 'acme', absolute: false))->toBe('/admin/acme/brand/color');
});

it('sends guests to the login', function (): void {
    $this->get(route('tenant.brand.edit', 'acme'))->assertRedirect(route('login'));
});

it('shows the owner a company with no brand yet', function (): void {
    $this->actingAs($this->owner)
        ->get(route('tenant.brand.edit', $this->tenant))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tenancy/brand')
            ->where('logo', null)
            ->where('darkLogo', null)
            ->where('color', null)
            ->where('accent', null));
});

it('shows the logos it has and its accent, with what the palette did to it in each mode', function (): void {
    $this->tenant->forceFill(['logo_path' => 'logos/a.png', 'logo_dark_path' => 'logos/b.png', 'brand_color' => '#1f3a8a'])->save();

    $this->actingAs($this->owner)
        ->get(route('tenant.brand.edit', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('logo', Storage::disk('public')->url('logos/a.png'))
            ->where('darkLogo', Storage::disk('public')->url('logos/b.png'))
            ->where('color', '#1f3a8a')
            // On the light page the navy already reads: it stays. On the dark one it barely does: it is lightened.
            ->where('accent.light', ['shown' => '#1f3a8a', 'picked' => 10.3, 'reached' => 10.3])
            ->where('accent.dark.shown', fn (string $hex): bool => $hex !== '#1f3a8a')
            ->where('accent.dark.picked', 1.8)
            ->where('accent.dark.reached', fn (float $ratio): bool => $ratio >= 4.5));
});

it('sends the page only the brand: no person, no member, no address', function (): void {
    $this->actingAs($this->owner)
        ->get(route('tenant.brand.edit', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('members')
            ->missing('employees')
            ->missing('answers')
            ->missing('responses'));
});

it('lets the owner upload the logo and the dark logo in one go', function (): void {
    $this->actingAs($this->owner)
        ->from(route('tenant.brand.edit', $this->tenant))
        ->put(route('tenant.brand.logos.update', $this->tenant), [
            'logo' => UploadedFile::fake()->image('a.png', 300, 120),
            'logo_dark' => UploadedFile::fake()->image('b.png', 300, 120),
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('tenant.brand.edit', $this->tenant))
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Logo guardado.']]);

    $tenant = $this->tenant->refresh();

    expect($tenant->logo_path)->toStartWith("logos/{$tenant->id}/")
        ->and($tenant->logo_dark_path)->toStartWith("logos/{$tenant->id}/");
    expect(AuditEntry::query()->pluck('event')->all())->toBe(['tenant.logo_updated', 'tenant.logo_dark_updated']);
});

it('keeps the logo it has when only the dark one comes', function (): void {
    $this->actingAs($this->owner)->put(route('tenant.brand.logos.update', $this->tenant), ['logo' => UploadedFile::fake()->image('a.png', 300, 120)]);
    $light = $this->tenant->refresh()->logo_path;

    $this->actingAs($this->owner)->put(route('tenant.brand.logos.update', $this->tenant), ['logo_dark' => UploadedFile::fake()->image('b.png', 300, 120)])
        ->assertSessionHasNoErrors();

    expect($this->tenant->refresh()->logo_path)->toBe($light)->and($this->tenant->logo_dark_path)->not->toBeNull();
});

it('asks for a file', function (): void {
    $this->actingAs($this->owner)->put(route('tenant.brand.logos.update', $this->tenant), [])
        ->assertSessionHasErrors(['logo' => 'Elige un archivo.']);
});

it('refuses a dark logo while the company has no logo for light', function (): void {
    $this->actingAs($this->owner)->put(route('tenant.brand.logos.update', $this->tenant), ['logo_dark' => UploadedFile::fake()->image('b.png', 300, 120)])
        ->assertSessionHasErrors(['logo_dark' => 'Sube primero el logo para modo claro.']);

    expect($this->tenant->refresh()->logo_dark_path)->toBeNull();
});

it('takes only a PNG, JPG or WebP of up to 2 MB, from 40 px tall', function (Closure $file, bool $valid): void {
    $response = $this->actingAs($this->owner)->put(route('tenant.brand.logos.update', $this->tenant), ['logo' => $file()]);

    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('logo');
})->with([
    'an SVG' => [fn () => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'), false],
    'a PDF' => [fn () => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'), false],
    '2049 KB' => [fn () => UploadedFile::fake()->image('logo.png', 300, 120)->size(2049), false],
    '2048 KB' => [fn () => UploadedFile::fake()->image('logo.png', 300, 120)->size(2048), true],
    '39 px tall' => [fn () => UploadedFile::fake()->image('logo.png', 300, 39), false],
    '40 px tall' => [fn () => UploadedFile::fake()->image('logo.png', 300, 40), true],
]);

it('lets the owner take off the logo, and only the dark one', function (): void {
    $this->actingAs($this->owner)->put(route('tenant.brand.logos.update', $this->tenant), [
        'logo' => UploadedFile::fake()->image('a.png', 300, 120),
        'logo_dark' => UploadedFile::fake()->image('b.png', 300, 120),
    ]);

    $this->actingAs($this->owner)->delete(route('tenant.brand.logo-dark.destroy', $this->tenant))
        ->assertRedirect(route('tenant.brand.edit', $this->tenant))
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Logo para modo oscuro quitado.']]);

    expect($this->tenant->refresh()->logo_dark_path)->toBeNull()->and($this->tenant->logo_path)->not->toBeNull();

    $this->actingAs($this->owner)->delete(route('tenant.brand.logo.destroy', $this->tenant))
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Logo quitado.']]);

    expect($this->tenant->refresh()->logo_path)->toBeNull();
});

it('lets the owner pick the accent, and go back to Humetría\'s', function (): void {
    $this->actingAs($this->owner)->put(route('tenant.brand.color.update', $this->tenant), ['use_brand_color' => '1', 'brand_color' => '#1F3A8A'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('tenant.brand.edit', $this->tenant))
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Color guardado.']]);

    expect($this->tenant->refresh()->brand_color)->toBe('#1f3a8a');

    $this->actingAs($this->owner)->put(route('tenant.brand.color.update', $this->tenant), [])->assertSessionHasNoErrors();

    expect($this->tenant->refresh()->brand_color)->toBeNull();
});

it('takes only a six-digit hex accent', function (string $color): void {
    $this->actingAs($this->owner)->put(route('tenant.brand.color.update', $this->tenant), ['use_brand_color' => '1', 'brand_color' => $color])
        ->assertSessionHasErrors('brand_color');

    expect($this->tenant->refresh()->brand_color)->toBeNull();
})->with(['red', '#fff', '#12345g', 'e91e63', '#e91e63ff', '']);

it('refuses RH and a viewer, on the page and before validating a change', function (TenantRole $role): void {
    $this->actingAs(memberOf($this->tenant, $role));

    $this->get(route('tenant.brand.edit', $this->tenant))->assertForbidden();
    $this->from('/')->put(route('tenant.brand.logos.update', $this->tenant), [])->assertForbidden()->assertSessionHasNoErrors();
    $this->from('/')->put(route('tenant.brand.color.update', $this->tenant), ['use_brand_color' => '1', 'brand_color' => 'red'])->assertForbidden()->assertSessionHasNoErrors();
    $this->delete(route('tenant.brand.logo.destroy', $this->tenant))->assertForbidden();
    $this->delete(route('tenant.brand.logo-dark.destroy', $this->tenant))->assertForbidden();
})->with([TenantRole::Hr, TenantRole::Viewer]);

it('answers 404 to the owner of another company, by its URL', function (): void {
    $this->tenant->forceFill(['brand_color' => '#1f3a8a'])->save();
    $this->actingAs(ownerOf(Tenant::factory()->create(['slug' => 'otra'])));

    $this->get(route('tenant.brand.edit', $this->tenant))->assertNotFound();
    $this->put(route('tenant.brand.color.update', $this->tenant), [])->assertNotFound();
    $this->delete(route('tenant.brand.logo.destroy', $this->tenant))->assertNotFound();

    expect($this->tenant->refresh()->brand_color)->toBe('#1f3a8a');
});

it('is a page of a union too: its people see its brand as well', function (): void {
    $union = Tenant::factory()->union()->create(['slug' => 'sindicato']);
    $this->actingAs(ownerOf($union));

    $this->get(route('tenant.brand.edit', $union))->assertOk();
    $this->put(route('tenant.brand.color.update', $union), ['use_brand_color' => '1', 'brand_color' => '#e91e63'])->assertSessionHasNoErrors();

    expect($union->refresh()->brand_color)->toBe('#e91e63');
});
