<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Actions\RevokeCredential;
use App\Modules\WorkerAccess\Enums\EntryVia;
use App\Modules\WorkerAccess\Events\WorkerAccessRevoked;
use App\Modules\WorkerAccess\Exceptions\InvalidCredential;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Models\WorkerDeviceKey;
use App\Modules\WorkerAccess\Support\WebAuthnCeremony;
use App\Modules\WorkerAccess\Support\WorkerSessionStore;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\Support\SoftAuthenticator;

mutates(RevokeCredential::class);

beforeEach(function (): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $this->travelTo(CarbonImmutable::parse('2026-11-07 15:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
});

it('revokes a device at once: it no longer verifies, and the revocation goes to the audit trail and the log with ids only', function (): void {
    $phone = new SoftAuthenticator;
    $ceremony = resolve(WebAuthnCeremony::class);
    $key = $ceremony->verifyRegistration($this->ana->id, $phone->create($ceremony->registrationOptions($this->ana->id, 'Ana')));
    $device = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'credential_id' => $key->credentialId, 'public_key' => $key->publicKey]);
    Log::spy();

    resolve(RevokeCredential::class)->handle($device->id);

    expect($device->fresh()?->revoked_at?->toIso8601String())->toBe('2026-11-07T15:00:00+00:00')
        ->and($device->fresh()?->revoked_reason)->toBe('revoked_by_hr')
        ->and(fn () => $ceremony->verifyAssertion('s', $phone->get($ceremony->assertionOptions('s'), $this->ana->id)))->toThrow(InvalidCredential::class);
    $entry = AuditEntry::query()->where('event', 'worker_access.credential_revoked')->sole();
    expect($entry)->subject_id->toBe($device->id)->metadata->toBe(['employee_id' => $this->ana->id]);
    Log::shouldHaveReceived('info')->once()->with('worker_access.credential_revoked', ['key_id' => $device->id, 'employee_id' => $this->ana->id]);
});

it('keeps when a device was first revoked, writing nothing again', function (): void {
    $device = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    resolve(RevokeCredential::class)->handle($device->id);
    $this->travel(1)->hour();

    resolve(RevokeCredential::class)->handle($device->id);

    expect($device->fresh()?->revoked_at?->toIso8601String())->toBe('2026-11-07T15:00:00+00:00')
        ->and(AuditEntry::query()->where('event', 'worker_access.credential_revoked')->count())->toBe(1);
});

it('does not revoke a device of another company', function (): void {
    $other = WorkerCredential::factory()->create();

    expect(fn () => resolve(RevokeCredential::class)->handle($other->id))->toThrow(ModelNotFoundException::class);
    workIn(Tenant::query()->findOrFail($other->tenant_id));
    expect($other->fresh()?->revoked_at)->toBeNull();
});

it('stops the device keys of the person too: a phone that someone else set up no longer signs marks offline', function (): void {
    $device = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $phoneKey = WorkerDeviceKey::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $otherKey = WorkerDeviceKey::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id])->id]);

    resolve(RevokeCredential::class)->handle($device->id);

    expect($phoneKey->refresh())->revoked_reason->toBe('revoked_by_hr')->revoked_at->not->toBeNull()
        ->and($otherKey->refresh()->revoked_at)->toBeNull()
        ->and(AuditEntry::query()->where('event', 'worker_access.credential_revoked')->sole()->metadata)->toBe(['employee_id' => $this->ana->id, 'device_keys_revoked' => 1]);
});

it('ends every session of the person, also one opened with RH\'s link that registered the key, so it cannot register another', function (EntryVia $via): void {
    $device = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    enteredAs($this->ana->id, $via, $via === EntryVia::Key ? $device->id : null);
    $this->travel(1)->seconds();

    resolve(RevokeCredential::class)->handle($device->id);

    expect(resolve(WorkerSessionStore::class)->current())->toBeNull();
})->with([EntryVia::Key, EntryVia::IssuedLink]);

it('leaves the sessions alone when the key was already revoked', function (): void {
    $device = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'revoked_at' => now()->subHour()]);
    enteredAs($this->ana->id, EntryVia::IssuedLink);
    $this->travel(1)->seconds();

    resolve(RevokeCredential::class)->handle($device->id);

    expect(resolve(WorkerSessionStore::class)->current())->not->toBeNull();
});

it('says that the access of the person was revoked, once, and not when it is revoked again', function (): void {
    Event::fake([WorkerAccessRevoked::class]);
    $device = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    resolve(RevokeCredential::class)->handle($device->id);
    resolve(RevokeCredential::class)->handle($device->id);

    Event::assertDispatchedTimes(WorkerAccessRevoked::class, 1);
    Event::assertDispatched(WorkerAccessRevoked::class, fn (WorkerAccessRevoked $event): bool => $event->employeeId === $this->ana->id && $event->reason === 'revoked_by_hr' && $event->credentialId === $device->id);
});
