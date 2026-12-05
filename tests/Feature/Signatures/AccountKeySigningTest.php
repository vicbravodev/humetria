<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\AccountKeys;
use App\Modules\Signatures\Support\Manifest;
use App\Modules\Signatures\Support\PendingStore;
use App\Modules\Signatures\Support\Signing;
use App\Modules\Signatures\Support\StoredAssertion;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\WorkerSignatures;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Support\WebAuthn;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\FakeSignableSource;
use Tests\Support\SoftAuthenticator;
use Webauthn\PublicKeyCredential;

mutates(AccountKeys::class, Signing::class, PendingStore::class, StoredAssertion::class);

/** An account's passkey, registered as Fortify registers it. */
function accountPasskey(User $user): array
{
    $device = new SoftAuthenticator;
    $options = (new GenerateRegistrationOptions)($user);
    $answer = $device->create(WebAuthn::toBrowserArray($options));
    $passkey = (new StorePasskey)($user, 'Llave', WebAuthn::fromJson(json_encode($answer, JSON_THROW_ON_ERROR), PublicKeyCredential::class), $options);

    return [$device, $passkey];
}

beforeEach(function (): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->rosa = User::factory()->create(['name' => 'Rosa Méndez']);
    [$this->device, $this->passkey] = accountPasskey($this->rosa);

    $this->source = new FakeSignableSource;
    app()->instance(FakeSignableSource::class, $this->source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);

    $this->signer = Signer::account($this->rosa->id);
    $this->document = $this->source->find(FakeSignableSource::KIND, 'risk-1', $this->signer);
    $this->stroke = Stroke::fromInput(['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10], [20, 5]]]]);
    $this->signing = resolve(DocumentSignatures::class);
    $this->apply = fn (string $id, SignableDocument $frozen): bool => $this->source->signed($frozen, $this->signer, $id);
});

it('an account key signs the manifest hash and the acta keeps a copy of its public key', function (): void {
    Log::spy();
    $pending = $this->signing->beginWithAccountKey($this->document, $this->rosa->id, $this->stroke);
    $answer = $this->device->get($pending?->options ?? [], $this->rosa->getPasskeyUserHandle());

    $result = $this->signing->complete($pending?->id ?? '', $answer, $this->apply);

    expect($result->status)->toBe('signed');
    $signature = Signature::query()->findOrFail($result->signatureId);
    $clientData = json_decode(Base64UrlSafe::decodeNoPadding($answer['response']['clientDataJSON']), true);
    $manifest = Manifest::hash($this->tenant->id, $this->signer, 'Rosa Méndez', $this->document, $this->stroke, $signature->id);

    expect($clientData['challenge'])->toBe(Base64UrlSafe::encodeUnpadded($manifest))
        ->and($pending?->options['allowCredentials'])->toBe([['type' => 'public-key', 'id' => $this->passkey->credential_id]])
        ->and($pending?->options['userVerification'])->toBe('required')
        ->and($signature->manifest_sha256)->toBe(bin2hex($manifest))
        ->and($signature->only(['signer_employee_id', 'signer_user_id', 'signer_name', 'badge_id']))->toBe([
            'signer_employee_id' => null,
            'signer_user_id' => $this->rosa->id,
            'signer_name' => 'Rosa Méndez',
            'badge_id' => null,
        ])
        ->and($signature->method)->toBe(SignatureMethod::AccountKey)
        ->and($signature->key_credential_id)->toBe($this->passkey->credential_id)
        ->and($signature->key_public_key)->toBe($this->passkey->credential['credentialPublicKey'])
        ->and($signature->key_user_handle)->toBe(Base64UrlSafe::encodeUnpadded($this->rosa->getPasskeyUserHandle()))
        ->and($signature->key_rp_id)->toBe('localhost')
        ->and($signature->key_origin)->toBe('http://localhost')
        ->and($signature->assertion)->toEqual($answer)
        ->and($this->source->acknowledged)->toBe([['risk-1', $signature->id]])
        ->and(StoredAssertion::holds($signature))->toBeTrue();

    Log::shouldHaveReceived('info')->with('signatures.recorded', ['signature_id' => $signature->id, 'kind' => FakeSignableSource::KIND, 'method' => 'account_key'])->once();
});

it('an account without a passkey cannot begin', function (): void {
    $withoutKey = User::factory()->create();

    expect($this->signing->beginWithAccountKey($this->document, $withoutKey->id, $this->stroke))->toBeNull()
        ->and($this->signing->beginWithAccountKey($this->document, $withoutKey->id + 1000, $this->stroke))->toBeNull();
});

it('another user\'s passkey is refused', function (): void {
    $other = User::factory()->create();
    [$othersDevice] = accountPasskey($other);
    $pending = $this->signing->beginWithAccountKey($this->document, $this->rosa->id, $this->stroke);

    $result = $this->signing->complete($pending?->id ?? '', $othersDevice->get($pending?->options ?? [], $other->getPasskeyUserHandle()), $this->apply);

    expect($result->status)->toBe('unverified')
        ->and(Signature::query()->count())->toBe(0)
        ->and($this->source->acknowledged)->toBe([]);
});

it('refuses an answer when the account is gone before it completes', function (): void {
    $pending = $this->signing->beginWithAccountKey($this->document, $this->rosa->id, $this->stroke);
    $answer = $this->device->get($pending?->options ?? [], $this->rosa->getPasskeyUserHandle());
    $this->rosa->delete();

    expect($this->signing->complete($pending?->id ?? '', $answer, $this->apply)->status)->toBe('unverified')
        ->and(Signature::query()->count())->toBe(0);
});

it('a signature over another hash is refused', function (): void {
    $pending = $this->signing->beginWithAccountKey($this->document, $this->rosa->id, $this->stroke);
    $answer = $this->device->get($pending?->options ?? [], $this->rosa->getPasskeyUserHandle(), challenge: Base64UrlSafe::encodeUnpadded(random_bytes(32)));

    expect($this->signing->complete($pending?->id ?? '', $answer, $this->apply)->status)->toBe('unverified')
        ->and(Signature::query()->count())->toBe(0);
});

it('a stroke on a document without stroke is refused', function (): void {
    $this->source->withStroke = false;
    $document = $this->source->find(FakeSignableSource::KIND, 'risk-1', $this->signer);

    expect(fn () => $this->signing->beginWithAccountKey($document, $this->rosa->id, $this->stroke))->toThrow(InvalidArgumentException::class);
});

it('a document that changed in between is refused', function (): void {
    $pending = $this->signing->beginWithAccountKey($this->document, $this->rosa->id, $this->stroke);
    $answer = $this->device->get($pending?->options ?? [], $this->rosa->getPasskeyUserHandle());
    $this->source->text = 'Otra evaluación.';

    expect($this->signing->complete($pending?->id ?? '', $answer, $this->apply)->status)->toBe('changed')
        ->and(Signature::query()->count())->toBe(0);
});

it('verifies after the user\'s passkey is deleted', function (): void {
    $pending = $this->signing->beginWithAccountKey($this->document, $this->rosa->id, $this->stroke);
    $result = $this->signing->complete($pending?->id ?? '', $this->device->get($pending?->options ?? [], $this->rosa->getPasskeyUserHandle()), $this->apply);

    $this->rosa->delete();

    expect(Passkey::query()->count())->toBe(0)
        ->and(StoredAssertion::holds(Signature::query()->findOrFail($result->signatureId)))->toBeTrue();
});

it('takes nothing but a pending of exactly one signer', function (Closure $bend): void {
    $pending = $this->signing->beginWithAccountKey($this->document, $this->rosa->id, $this->stroke);
    $answer = $this->device->get($pending?->options ?? [], $this->rosa->getPasskeyUserHandle());
    $key = 'signatures:pending:'.$this->tenant->id.':'.hash('sha256', $pending?->id ?? '');
    Cache::put($key, Crypt::encryptString(json_encode($bend(json_decode(Crypt::decryptString(Cache::get($key)), true)))), 60);
    $this->mock(WorkerSignatures::class)->shouldNotReceive('verifyBound');
    $this->mock(VerifyPasskey::class)->shouldNotReceive('__invoke');

    expect(resolve(DocumentSignatures::class)->complete($pending?->id ?? '', $answer, $this->apply)->status)->toBe('unverified')
        ->and(Signature::query()->count())->toBe(0);
})->with([
    'a person and an account' => [fn (array $data): array => [...$data, 'employee' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa']],
    'an account of another type' => [fn (array $data): array => [...$data, 'user' => (string) $data['user']]],
    'no one' => [fn (array $data): array => [...$data, 'user' => null]],
]);

it('verifies only a passkey of the very account it is given, even when the options allow another one', function (): void {
    $other = User::factory()->create();
    [$othersDevice] = accountPasskey($other);
    $keys = resolve(AccountKeys::class);
    $options = $keys->options($other, random_bytes(32));
    $answer = $othersDevice->get($options, $other->getPasskeyUserHandle());

    expect($keys->verify($this->rosa, $options, $answer))->toBeNull()
        ->and($keys->verify($other, $options, $answer))->not->toBeNull();
});
