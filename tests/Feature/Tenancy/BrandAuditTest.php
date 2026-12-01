<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Tenancy\Actions\RemoveTenantLogo;
use App\Modules\Tenancy\Actions\SetTenantBrandColor;
use App\Modules\Tenancy\Actions\SetTenantLogo;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
 * Changing the face of a company before all its people is worth the audit trail, whoever does it (the owner in
 * «Configuración › Marca» or the superadmin from the console): what changed, never the file.
 */

beforeEach(function (): void {
    Storage::fake('public');
    $this->tenant = Tenant::factory()->create();
});

/** @return list<array{event: string, metadata: array<string, mixed>}> */
function brandAudit(Tenant $tenant): array
{
    return AuditEntry::query()->where('tenant_id', $tenant->id)->where('subject_id', $tenant->id)->orderBy('created_at')->orderBy('id')->get()
        ->map(fn (AuditEntry $entry): array => ['event' => $entry->event, 'metadata' => $entry->metadata])->all();
}

it('records a new logo and a new dark logo', function (): void {
    $file = UploadedFile::fake()->image('logo.png', 300, 120);

    resolve(SetTenantLogo::class)->handle($this->tenant, $file->getRealPath());
    resolve(SetTenantLogo::class)->handle($this->tenant, $file->getRealPath(), dark: true);

    expect(brandAudit($this->tenant))->toBe([
        ['event' => 'tenant.logo_updated', 'metadata' => []],
        ['event' => 'tenant.logo_dark_updated', 'metadata' => []],
    ]);
});

it('records the logo taken off, and only the dark one', function (): void {
    resolve(RemoveTenantLogo::class)->handle($this->tenant, onlyDark: true);
    resolve(RemoveTenantLogo::class)->handle($this->tenant);

    expect(brandAudit($this->tenant))->toBe([
        ['event' => 'tenant.logo_dark_removed', 'metadata' => []],
        ['event' => 'tenant.logo_removed', 'metadata' => []],
    ]);
});

it('records the accent it had and the one it has', function (): void {
    resolve(SetTenantBrandColor::class)->handle($this->tenant, '#1F3A8A');
    resolve(SetTenantBrandColor::class)->handle($this->tenant->refresh(), null);

    // jsonb keeps its keys in its own order.
    expect(brandAudit($this->tenant))->toEqual([
        ['event' => 'tenant.brand_color_updated', 'metadata' => ['from' => null, 'to' => '#1f3a8a']],
        ['event' => 'tenant.brand_color_updated', 'metadata' => ['from' => '#1f3a8a', 'to' => null]],
    ]);
});

it('records nothing when the accent stays as it was (the console saves it with every logo)', function (): void {
    resolve(SetTenantBrandColor::class)->handle($this->tenant, '#1f3a8a');
    resolve(SetTenantBrandColor::class)->handle($this->tenant->refresh(), '#1F3A8A');
    resolve(SetTenantBrandColor::class)->handle(Tenant::factory()->create(), null);

    expect(AuditEntry::query()->where('event', 'tenant.brand_color_updated')->count())->toBe(1);
});
