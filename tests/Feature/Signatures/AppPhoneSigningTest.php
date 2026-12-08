<?php

declare(strict_types=1);

use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\Signing;
use App\Modules\Signatures\Support\StoredAssertion;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSession;
use App\Modules\WorkerAccess\Support\OpenSslDeviceKeys;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\FakeSignableSource;
use Tests\Support\SoftDeviceKey;

mutates(Signing::class, StoredAssertion::class, OpenSslDeviceKeys::class);

/* The person signs a document from the app: the phone of their session signs `sign:` and the manifest's hash (contract docs/api/marcar.md §3). */
beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);
    $this->phone = new SoftDeviceKey;
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => $this->phone->publicKey()]);

    $this->source = new FakeSignableSource;
    app()->instance(FakeSignableSource::class, $this->source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);
    $this->signer = Signer::person($this->ana->id);
    $this->document = $this->source->find(FakeSignableSource::KIND, 'policy-1', $this->signer);
    $this->apply = fn (string $id, SignableDocument $frozen): bool => $this->source->signed($frozen, $this->signer, $id);
});

/** The app's session of `$key` holds in this request, as RequireAppSession leaves it. */
function inAppSessionOf(WorkerCredential $key): DocumentSignatures
{
    (new AppSession(new WorkerIdentity($key->tenant_id, $key->employee_id, 'Acme', 'Ana López'), $key->id, CarbonImmutable::now()))->remember(request());

    return resolve(DocumentSignatures::class);
}

/** What the phone sends: `$prefix` and the 32 bytes of the challenge, signed. */
function phoneSigns(SoftDeviceKey $phone, string $challenge, string $prefix = 'sign:'): string
{
    return $phone->sign($prefix.Base64UrlSafe::decodeNoPadding($challenge));
}

it('keeps an acta of the phone: its key, the person as handle and the signature, which verifies by itself', function (): void {
    $signing = inAppSessionOf($this->key);
    $pending = $signing->beginWithAppPhone($this->document, $this->ana->id, null);
    $signature = phoneSigns($this->phone, $pending->options['challenge']);

    $result = $signing->completeWithAppPhone($pending->id, $signature, $this->apply);

    expect($result->status)->toBe('signed');
    $acta = Signature::query()->findOrFail($result->signatureId);
    expect($acta->method)->toBe(SignatureMethod::AppKey)
        ->and($acta->only(['signer_employee_id', 'signer_name', 'key_credential_id', 'key_public_key', 'key_user_handle', 'assertion', 'key_rp_id', 'key_origin', 'badge_id']))->toBe([
            'signer_employee_id' => $this->ana->id,
            'signer_name' => 'Ana López',
            'key_credential_id' => $this->key->id,
            'key_public_key' => $this->phone->publicKey(),
            'key_user_handle' => $this->ana->id,
            'assertion' => ['signature' => $signature],
            'key_rp_id' => null,
            'key_origin' => null,
            'badge_id' => null,
        ])
        ->and($acta->manifest_sha256)->toBe(bin2hex(Base64UrlSafe::decodeNoPadding($pending->options['challenge'])))
        ->and($this->source->acknowledged)->toBe([['policy-1', $acta->id]])
        ->and(StoredAssertion::holds($acta))->toBeTrue();

    // The acta proves itself after the phone is revoked.
    $this->key->forceFill(['revoked_at' => now()])->save();

    expect(StoredAssertion::holds($acta->fresh() ?? $acta))->toBeTrue();
});

it('gives the phone only the hash to sign', function (): void {
    expect(array_keys(inAppSessionOf($this->key)->beginWithAppPhone($this->document, $this->ana->id, null)->options))->toBe(['challenge']);
});

it('keeps nothing for a signature the phone of the session did not make over this hash', function (Closure $phone, string $prefix): void {
    $signing = inAppSessionOf($this->key);
    $pending = $signing->beginWithAppPhone($this->document, $this->ana->id, null);

    expect($signing->completeWithAppPhone($pending->id, phoneSigns($phone(), $pending->options['challenge'], $prefix), $this->apply)->status)->toBe('unverified')
        ->and(Signature::query()->count())->toBe(0)
        ->and($this->source->acknowledged)->toBe([]);
})->with([
    'another key' => [fn (): SoftDeviceKey => new SoftDeviceKey, 'sign:'],
    'a signature to mark' => [fn (): SoftDeviceKey => test()->phone, 'mark:'],
    'a signature to enter' => [fn (): SoftDeviceKey => test()->phone, 'session:'],
]);

it('takes a pending once', function (): void {
    $signing = inAppSessionOf($this->key);
    $pending = $signing->beginWithAppPhone($this->document, $this->ana->id, null);
    $signature = phoneSigns($this->phone, $pending->options['challenge']);

    expect($signing->completeWithAppPhone($pending->id, $signature, $this->apply)->status)->toBe('signed')
        ->and($signing->completeWithAppPhone($pending->id, $signature, $this->apply)->status)->toBe('unverified')
        ->and(Signature::query()->count())->toBe(1);
});

it('completes a pending only with the phone of the person who began it', function (): void {
    $pending = inAppSessionOf($this->key)->beginWithAppPhone($this->document, $this->ana->id, null);
    $bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $brunoPhone = new SoftDeviceKey;
    $brunoKey = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $bruno->id, 'public_key' => $brunoPhone->publicKey()]);

    expect(inAppSessionOf($brunoKey)->completeWithAppPhone($pending->id, phoneSigns($brunoPhone, $pending->options['challenge']), $this->apply)->status)->toBe('unverified')
        ->and(Signature::query()->count())->toBe(0);
});

it('signs nothing with a phone that was revoked', function (): void {
    $signing = inAppSessionOf($this->key);
    $pending = $signing->beginWithAppPhone($this->document, $this->ana->id, null);
    $this->key->forceFill(['revoked_at' => now()])->save();

    expect($signing->completeWithAppPhone($pending->id, phoneSigns($this->phone, $pending->options['challenge']), $this->apply)->status)->toBe('unverified');
});

it('does not verify an acta of the phone against another key, another handle or another signature', function (string $column, Closure $value): void {
    $signing = inAppSessionOf($this->key);
    $pending = $signing->beginWithAppPhone($this->document, $this->ana->id, null);
    $acta = Signature::query()->findOrFail($signing->completeWithAppPhone($pending->id, phoneSigns($this->phone, $pending->options['challenge']), $this->apply)->signatureId);
    $acta->setRawAttributes([...$acta->getAttributes(), $column => $value()], true);

    expect(StoredAssertion::holds($acta))->toBeFalse();
})->with([
    'another key' => ['key_public_key', fn (): string => (new SoftDeviceKey)->publicKey()],
    'a key that is not one' => ['key_public_key', fn (): string => 'nothing'],
    'another handle' => ['key_user_handle', fn (): string => EmployeeFactory::new()->create(['tenant_id' => test()->tenant->id])->id],
    'no signature' => ['assertion', fn (): string => '{}'],
    'a signature that is not one' => ['assertion', fn (): string => '{"signature":"AA"}'],
]);
