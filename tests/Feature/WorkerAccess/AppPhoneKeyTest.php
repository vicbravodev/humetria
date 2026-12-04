<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Actions\IssueAccessLink;
use App\Modules\WorkerAccess\Actions\SendProofCode;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use App\Modules\WorkerAccess\Data\InvitationOutcome;
use App\Modules\WorkerAccess\Enums\KeyKind;
use App\Modules\WorkerAccess\Enums\PhonePlatform;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\CompanyWorkerCredentials;
use App\Modules\WorkerAccess\Support\KeyAllowance;
use App\Modules\WorkerAccess\Support\ProofSteps;
use App\Modules\WorkerAccess\Support\WebAuthnCeremony;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\SoftAuthenticator;

mutates(KeyAllowance::class, CompanyWorkerCredentials::class);

/* The phone of the app is a key of the person like any other, but it signs nothing of the web portal (criterio 5.1). */
beforeEach(function (): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $this->travelTo(CarbonImmutable::parse('2026-12-04 15:00:00', 'UTC'));
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López', 'email' => 'ana@acme.test']);
});

function phoneOf(object $test, array $attributes = []): WorkerCredential
{
    return WorkerCredential::factory()->appPhone()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id, ...$attributes]);
}

it('is a key of kind device with its platform; a passkey stays a passkey', function (): void {
    expect(phoneOf($this)->refresh())->kind->toBe(KeyKind::Device)->platform->toBe(PhonePlatform::Ios)
        ->and(WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id])->refresh())->kind->toBe(KeyKind::Passkey)->platform->toBeNull();
});

it('does not use up the passkeys of the portal, but counts as a key of the person', function (): void {
    config(['worker_access.max_keys' => 1]);
    phoneOf($this);
    $keys = resolve(WorkerCredentials::class);

    expect(KeyAllowance::inUse($this->ana->id))->toBe(0)
        ->and(KeyAllowance::full($this->ana->id))->toBeFalse()
        ->and(KeyAllowance::hasKey($this->ana->id))->toBeTrue()
        ->and($keys->hasPasskey($this->ana->id))->toBeFalse()
        ->and($keys->countsByEmployee([$this->ana->id])[$this->ana->id]->active)->toBe(1);
});

it('says a person has a passkey only while one of theirs is in use', function (): void {
    $passkey = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $keys = resolve(WorkerCredentials::class);

    expect($keys->hasPasskey($this->ana->id))->toBeTrue();

    $passkey->update(['revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr']);
    expect($keys->hasPasskey($this->ana->id))->toBeFalse();
});

it('does not hand HR a link for a person nothing reaches who has the phone: it would replace it', function (): void {
    $this->ana->update(['email' => null]);
    phoneOf($this);

    expect(resolve(IssueAccessLink::class)->handle($this->ana->id, memberOf($this->tenant, App\Modules\Tenancy\Enums\TenantRole::Hr)->id)->status)->toBe(InvitationOutcome::HAS_KEY);
});

it('asks a person with only the phone for their key, never a code by email', function (): void {
    phoneOf($this);

    expect(resolve(ProofSteps::class)->mode($this->ana->id))->toBe('key');

    resolve(SendProofCode::class)->handle($this->ana->id, 'browser');
    Notification::assertNothingSent();
});

it('shows the proof page of the portal to a person with only the phone, asking for their key', function (): void {
    phoneOf($this);
    enteredAs($this->ana->id, App\Modules\WorkerAccess\Enums\EntryVia::RequestedLink);

    $this->get(route('worker.proof.show', 'acme'))->assertOk()
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->component('worker-access/proof')->where('step.mode', 'key'));
});

it('never takes the phone for a passkey: neither a signature of the browser nor an offline one verifies against it', function (): void {
    $ceremony = resolve(WebAuthnCeremony::class);
    $browser = new SoftAuthenticator;
    $made = $ceremony->verifyRegistration($this->ana->id, $browser->create($ceremony->registrationOptions($this->ana->id, 'Ana')));
    phoneOf($this, ['credential_id' => $made->credentialId, 'public_key' => $made->publicKey]);

    expect(fn () => $ceremony->verifyAssertion('s', $browser->get($ceremony->assertionOptions('s'), $this->ana->id)))
        ->toThrow(App\Modules\WorkerAccess\Exceptions\InvalidCredential::class);

    $challenge = random_bytes(32);
    $options = [...$ceremony->assertionOptions('o'), 'challenge' => rtrim(strtr(base64_encode($challenge), '+/', '-_'), '=')];
    expect(fn () => $ceremony->verifyChallenge($challenge, $browser->get($options, $this->ana->id), CarbonImmutable::now()))
        ->toThrow(App\Modules\WorkerAccess\Exceptions\InvalidCredential::class);
});

it('has the database keep one phone in use per person, and a platform only on phones', function (Closure $write): void {
    phoneOf($this);

    expect(fn () => DB::transaction(fn () => $write($this)))->toThrow(QueryException::class);
})->with([
    'a second phone in use' => [fn (object $test) => phoneOf($test)],
    'a phone with no platform' => [fn (object $test) => phoneOf($test, ['platform' => null, 'revoked_at' => now(), 'revoked_reason' => 'removed'])],
    'a passkey with a platform' => [fn (object $test) => phoneOf($test, ['kind' => 'passkey', 'revoked_at' => now(), 'revoked_reason' => 'removed'])],
    'a kind nobody knows' => [fn (object $test) => DB::table('worker_credentials')->update(['kind' => 'card'])],
]);

it('keeps the replaced and removed phones, and lets another take their place', function (string $reason): void {
    phoneOf($this, ['revoked_at' => now(), 'revoked_reason' => $reason]);

    expect(phoneOf($this)->exists)->toBeTrue();
})->with(['replaced', 'removed']);
