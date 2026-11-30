<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Tenancy\Contracts\CompanyTerm;
use App\Modules\Tenancy\Enums\TenantRestriction;
use App\Modules\Tenancy\Enums\TenantStatus;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantTerm;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

mutates(TenantTerm::class);

beforeEach(fn () => $this->travelTo('2026-12-05 18:00 UTC'));

it('moves «Activa hasta» forward, turning a trial into an active company, with a log and an audit entry', function (): void {
    Log::spy();
    $tenant = Tenant::factory()->create(['trial_started_at' => now()->subDays(20), 'active_until' => null]);
    $until = CarbonImmutable::parse('2027-01-01 06:00 UTC');

    expect(resolve(CompanyTerm::class)->extendTo($tenant->id, $until))->toBeTrue()
        ->and($tenant->refresh()->active_until?->equalTo($until))->toBeTrue()
        ->and($tenant->status())->toBe(TenantStatus::Active);
    Log::shouldHaveReceived('info')->once()->with('tenant.term_extended', ['tenant_id' => $tenant->id, 'active_until' => '2027-01-01T06:00:00+00:00']);
    $entry = AuditEntry::query()->where('event', 'tenant.term_extended')->sole();
    expect($entry->subject_id)->toBe($tenant->id)
        ->and($entry->metadata)->toBe(['active_until' => '2027-01-01T06:00:00+00:00']);
});

it('never moves it back nor writes anything when it already reaches that far', function (string $current): void {
    $tenant = Tenant::factory()->create(['active_until' => $current]);

    expect(resolve(CompanyTerm::class)->extendTo($tenant->id, CarbonImmutable::parse('2027-01-01 06:00 UTC')))->toBeFalse()
        ->and($tenant->refresh()->active_until?->toIso8601String())->toBe(CarbonImmutable::parse($current)->toIso8601String())
        ->and(AuditEntry::query()->count())->toBe(0);
})->with(['the same moment' => ['2027-01-01 06:00 UTC'], 'later' => ['2027-06-01 06:00 UTC']]);

it('never lifts what a person decided: a suspended company stays suspended', function (): void {
    $tenant = Tenant::factory()->create(['active_until' => '2026-12-01 06:00 UTC', 'restriction' => TenantRestriction::Suspended, 'restriction_reason' => 'Fraude', 'restricted_at' => now()]);

    resolve(CompanyTerm::class)->extendTo($tenant->id, CarbonImmutable::parse('2027-01-01 06:00 UTC'));

    expect($tenant->refresh()->restriction)->toBe(TenantRestriction::Suspended)
        ->and($tenant->status())->toBe(TenantStatus::Suspended)
        ->and($tenant->active_until?->toIso8601String())->toBe('2027-01-01T06:00:00+00:00');
});

it('ignores a company that does not exist', function (): void {
    expect(resolve(CompanyTerm::class)->extendTo((string) Illuminate\Support\Str::uuid(), CarbonImmutable::parse('2027-01-01')))->toBeFalse();
});
