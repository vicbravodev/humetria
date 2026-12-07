<?php

declare(strict_types=1);

use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\IgnoreCounter;
use App\Modules\Signatures\Support\Manifest;
use App\Modules\Signatures\Support\StoredAssertion;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\WorkerKeys;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Signatures\SignatureFactory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\FakeSignableSource;
use Tests\Support\SoftAuthenticator;

mutates(StoredAssertion::class, IgnoreCounter::class);

/*
 * An acta proves itself from its own columns: its manifest, rebuilt from them, is the hash it stored, and the key's answer it
 * kept verifies against the copy of the public key it kept. Neither the key's row nor its revocation is asked.
 */

beforeEach(function (): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);

    // A synced passkey (counter always 0, backup eligible), as most phones have: the acta does not depend on either.
    $phone = new SoftAuthenticator(countsSignatures: false);
    $phone->backupEligible = true;
    $keys = resolve(WorkerKeys::class);
    $key = $keys->verifyRegistration($ana->id, $phone->create($keys->registrationOptions($ana->id, 'Ana')));
    $this->credential = WorkerCredential::factory()->create([
        'tenant_id' => $this->tenant->id, 'employee_id' => $ana->id, 'credential_id' => $key?->credentialId,
        'public_key' => $key?->publicKey, 'backup_eligible' => true,
    ]);

    $source = new FakeSignableSource;
    app()->instance(FakeSignableSource::class, $source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);
    $document = $source->find(FakeSignableSource::KIND, 'policy-1', Signer::person($ana->id));
    $signing = resolve(DocumentSignatures::class);
    $pending = $signing->beginWithWorkerKey($document, $ana->id, Stroke::fromInput(['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10]]]]));
    $result = $signing->complete($pending->id, $phone->get($pending->options, $ana->id), fn (): bool => true);

    $this->signature = fn (): Signature => Signature::query()->findOrFail($result->signatureId);
});

it('verifies a key acta', function (): void {
    expect(StoredAssertion::holds(($this->signature)()))->toBeTrue();
});

it('verifies after the key is revoked', function (): void {
    $this->credential->update(['revoked_at' => now()]);

    expect(StoredAssertion::holds(($this->signature)()))->toBeTrue();
});

it('verifies after the key row is deleted', function (): void {
    $this->credential->delete();

    expect(StoredAssertion::holds(($this->signature)()))->toBeTrue();
});

it('does not verify when the stored text changes', function (): void {
    $id = ($this->signature)()->id;
    DB::statement('ALTER TABLE signatures DISABLE TRIGGER signatures_no_update_delete');
    DB::table('signatures')->where('id', $id)->update(['text' => Crypt::encryptString('Recibí otra política.')]);
    DB::statement('ALTER TABLE signatures ENABLE TRIGGER signatures_no_update_delete');

    expect(StoredAssertion::holds(($this->signature)()))->toBeFalse();
});

it('still verifies by its hashes when the text can no longer be decrypted', function (): void {
    $signature = ($this->signature)();
    $signature->setRawAttributes([...$signature->getAttributes(), 'text' => 'not decryptable'], true);

    expect(StoredAssertion::holds($signature))->toBeTrue();
});

it('does not verify when a column of the manifest changes', function (): void {
    $signature = ($this->signature)();
    $signature->setRawAttributes([...$signature->getAttributes(), 'signer_name' => 'Bruno Díaz'], true);

    expect(StoredAssertion::holds($signature))->toBeFalse();
});

it('does not verify when the stored hash matches the columns but the key signed another one', function (): void {
    $signature = ($this->signature)();
    $signature->setRawAttributes([...$signature->getAttributes(), 'signer_name' => 'Bruno Díaz'], true);
    $signature->setRawAttributes([...$signature->getAttributes(), 'manifest_sha256' => Manifest::ofSignature($signature)], true);

    expect(StoredAssertion::holds($signature))->toBeFalse();
});

it('does not verify against another public key or another user handle', function (string $column): void {
    $signature = ($this->signature)();
    $other = new SoftAuthenticator;
    $keys = resolve(WorkerKeys::class);
    $bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $replacement = ['key_public_key' => $keys->verifyRegistration($bruno->id, $other->create($keys->registrationOptions($bruno->id, 'Bruno')))?->publicKey, 'key_user_handle' => $bruno->id];
    $signature->setRawAttributes([...$signature->getAttributes(), $column => $replacement[$column]], true);

    expect(StoredAssertion::holds($signature))->toBeFalse();
})->with(['key_public_key', 'key_user_handle']);

it('does not verify a key acta whose answer is missing or broken', function (?string $assertion): void {
    $signature = ($this->signature)();
    $signature->setRawAttributes([...$signature->getAttributes(), 'assertion' => $assertion], true);

    expect(StoredAssertion::holds($signature))->toBeFalse();
})->with([
    'missing' => [null],
    'not a signature' => ['{"id":"AQ","rawId":"AQ","type":"public-key","response":{"clientDataJSON":"e30","authenticatorData":"AA","signature":"AA"}}'],
]);

it('does not verify a key acta whose answer is the key being created, not a signature', function (): void {
    $signature = ($this->signature)();
    $created = (new SoftAuthenticator)->create(resolve(WorkerKeys::class)->registrationOptions($signature->signer_employee_id ?? '', 'Ana'));
    $signature->setRawAttributes([...$signature->getAttributes(), 'assertion' => json_encode($created, JSON_THROW_ON_ERROR)], true);

    expect(StoredAssertion::holds($signature))->toBeFalse();
});

it('still verifies an old key acta after the relying party and the origins change', function (): void {
    config(['fortify.passkeys.relying_party_id' => 'humetria.example', 'fortify.passkeys.allowed_origins' => ['https://humetria.example']]);

    expect(StoredAssertion::holds(($this->signature)()))->toBeTrue();
});

it('does not verify against a wrong stored relying party or origin', function (string $column, string $value): void {
    $signature = ($this->signature)();
    $signature->setRawAttributes([...$signature->getAttributes(), $column => $value], true);

    expect(StoredAssertion::holds($signature))->toBeFalse();
})->with([
    'relying party' => ['key_rp_id', 'otro.example'],
    'origin' => ['key_origin', 'https://otro.example'],
]);

it('a badge acta verifies its hash only', function (): void {
    $badge = Signature::query()->findOrFail(SignatureFactory::new()->badge()->createOne(['tenant_id' => $this->tenant->id])->id);

    expect(StoredAssertion::holds($badge))->toBeTrue();

    $badge->setRawAttributes([...$badge->getAttributes(), 'manifest_sha256' => str_repeat('0', 64)], true);

    expect(StoredAssertion::holds($badge))->toBeFalse();
});

it('does not verify a person\'s acta signed by another person\'s key', function (): void {
    $signature = ($this->signature)();
    $bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $brunosPhone = new SoftAuthenticator;
    $keys = resolve(WorkerKeys::class);
    $key = $keys->verifyRegistration($bruno->id, $brunosPhone->create($keys->registrationOptions($bruno->id, 'Bruno')));
    // Bruno's key, with his own user handle, over the manifest that names Ana: every signature check passes but whose key it is.
    $answer = $brunosPhone->get(['challenge' => Base64UrlSafe::encodeUnpadded(hex2bin($signature->manifest_sha256))], $bruno->id);
    $signature->setRawAttributes([...$signature->getAttributes(), 'assertion' => json_encode($answer), 'key_credential_id' => $key?->credentialId, 'key_public_key' => $key?->publicKey, 'key_user_handle' => $bruno->id], true);

    expect(StoredAssertion::holds($signature))->toBeFalse();
});
