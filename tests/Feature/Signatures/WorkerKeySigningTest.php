<?php

declare(strict_types=1);

use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\Manifest;
use App\Modules\Signatures\Support\PendingSigning;
use App\Modules\Signatures\Support\PendingStore;
use App\Modules\Signatures\Support\Signing;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\WorkerKeys;
use App\Modules\WorkerAccess\Contracts\WorkerSignatures;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\FakeSignableSource;
use Tests\Support\SoftAuthenticator;

mutates(Signing::class, PendingStore::class, PendingSigning::class);

/** A person's phone with a key linked to them, as WorkerAccess links it. */
function linkedPhone(Tenant $tenant, string $employeeId): array
{
    $phone = new SoftAuthenticator;
    $keys = resolve(WorkerKeys::class);
    $key = $keys->verifyRegistration($employeeId, $phone->create($keys->registrationOptions($employeeId, 'Persona')));
    $credential = WorkerCredential::factory()->create([
        'tenant_id' => $tenant->id,
        'employee_id' => $employeeId,
        'credential_id' => $key?->credentialId,
        'public_key' => $key?->publicKey,
    ]);

    return [$phone, $credential];
}

beforeEach(function (): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);
    [$this->phone, $this->credential] = linkedPhone($this->tenant, $this->ana->id);

    $this->source = new FakeSignableSource;
    app()->instance(FakeSignableSource::class, $this->source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);

    $this->signer = Signer::person($this->ana->id);
    $this->document = $this->source->find(FakeSignableSource::KIND, 'policy-1', $this->signer);
    $this->stroke = Stroke::fromInput(['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10], [20, 5]]]]);
    $this->signing = resolve(DocumentSignatures::class);
    $this->apply = fn (string $id, SignableDocument $frozen): bool => $this->source->signed($frozen, $this->signer, $id);
});

/** Begins Ana's signature of `$document`, answers it with `$phone` and completes it. */
function signWith(object $test, SoftAuthenticator $phone, ?SignableDocument $document = null, ?Stroke $stroke = null, bool $withStroke = true): array
{
    $document ??= $test->document;
    $pending = $test->signing->beginWithWorkerKey($document, $test->ana->id, $withStroke ? ($stroke ?? $test->stroke) : null);
    $answer = $phone->get($pending->options, $test->ana->id);

    return [$test->signing->complete($pending->id, $answer, $test->apply), $answer, $pending];
}

it('records an acta whose challenge is the manifest hash', function (): void {
    Log::spy();

    [$result, $answer] = signWith($this, $this->phone);

    expect($result->status)->toBe('signed');
    $signature = Signature::query()->findOrFail($result->signatureId);
    $clientData = json_decode(Base64UrlSafe::decodeNoPadding($answer['response']['clientDataJSON']), true);
    $manifest = Manifest::hash($this->tenant->id, $this->signer, 'Ana López', $this->document, $this->stroke, $signature->id);

    expect($clientData['challenge'])->toBe(Base64UrlSafe::encodeUnpadded($manifest))
        ->and($signature->manifest_sha256)->toBe(bin2hex($manifest))
        ->and($signature->only(['tenant_id', 'signer_employee_id', 'signer_user_id', 'signer_name', 'kind', 'reference', 'title', 'text', 'file_sha256', 'badge_id']))->toBe([
            'tenant_id' => $this->tenant->id,
            'signer_employee_id' => $this->ana->id,
            'signer_user_id' => null,
            'signer_name' => 'Ana López',
            'kind' => FakeSignableSource::KIND,
            'reference' => 'policy-1',
            'title' => 'Política de prevención',
            'text' => $this->source->text,
            'file_sha256' => null,
            'badge_id' => null,
        ])
        ->and($signature->text_sha256)->toBe(Manifest::textSha256($this->source->text))
        ->and(Stroke::fromInput($signature->stroke)?->toArray())->toBe($this->stroke->toArray())
        ->and($signature->stroke_sha256)->toBe($this->stroke->sha256())
        ->and($signature->method)->toBe(SignatureMethod::WorkerKey)
        ->and($signature->key_credential_id)->toBe($this->credential->credential_id)
        ->and($signature->key_public_key)->toBe($this->credential->public_key)
        ->and($signature->key_user_handle)->toBe($this->ana->id)
        ->and($signature->key_rp_id)->toBe('localhost')
        ->and($signature->key_origin)->toBe('http://localhost')
        ->and($signature->assertion)->toEqual($answer)
        ->and($signature->verification_code)->toMatch('/\A[a-z0-9]{24}\z/')
        ->and($signature->signed_at->diffInSeconds(now(), true))->toBeLessThan(5)
        ->and($this->source->acknowledged)->toBe([['policy-1', $signature->id]]);

    Log::shouldHaveReceived('info')->with('signatures.recorded', ['signature_id' => $signature->id, 'kind' => FakeSignableSource::KIND, 'method' => 'worker_key'])->once();
});

it('gives each acta its own verification code', function (): void {
    [$first] = signWith($this, $this->phone);
    [$second] = signWith($this, $this->phone);

    expect(Signature::query()->pluck('verification_code')->unique())->toHaveCount(2)
        ->and($first->signatureId)->not->toBe($second->signatureId);
});

it('a signature over another hash is refused', function (): void {
    $pending = $this->signing->beginWithWorkerKey($this->document, $this->ana->id, $this->stroke);
    $answer = $this->phone->get($pending->options, $this->ana->id, challenge: Base64UrlSafe::encodeUnpadded(random_bytes(32)));

    $result = $this->signing->complete($pending->id, $answer, $this->apply);

    expect($result->status)->toBe('unverified')
        ->and($result->signatureId)->toBeNull()
        ->and(Signature::query()->count())->toBe(0)
        ->and($this->source->acknowledged)->toBe([]);
});

it('another person\'s key is refused', function (): void {
    $bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    [$brunosPhone] = linkedPhone($this->tenant, $bruno->id);
    $pending = $this->signing->beginWithWorkerKey($this->document, $this->ana->id, $this->stroke);

    $result = $this->signing->complete($pending->id, $brunosPhone->get($pending->options, $bruno->id), $this->apply);

    expect($result->status)->toBe('unverified')
        ->and(Signature::query()->count())->toBe(0);
});

it('the same pending twice records one acta', function (): void {
    [$first, $answer, $pending] = signWith($this, $this->phone);

    expect($first->status)->toBe('signed')
        ->and($this->signing->complete($pending->id, $answer, $this->apply)->status)->toBe('unverified');

    // Taken once: the second one does not even reach the key.
    $this->mock(WorkerSignatures::class)->shouldNotReceive('verifyBound');

    expect(resolve(DocumentSignatures::class)->complete($pending->id, $answer, $this->apply)->status)->toBe('unverified')
        ->and(Signature::query()->count())->toBe(1)
        ->and($this->source->acknowledged)->toHaveCount(1);
});

it('refuses a pending that expired or that another company began, before asking the key', function (Closure $meanwhile): void {
    $pending = $this->signing->beginWithWorkerKey($this->document, $this->ana->id, $this->stroke);
    $answer = $this->phone->get($pending->options, $this->ana->id);
    $meanwhile($this);
    $this->mock(WorkerSignatures::class)->shouldNotReceive('verifyBound');

    expect(resolve(DocumentSignatures::class)->complete($pending->id, $answer, $this->apply)->status)->toBe('unverified')
        ->and(Signature::query()->withoutGlobalScopes()->count())->toBe(0);
})->with([
    'after 61 seconds' => [fn (object $test) => $test->travel(61)->seconds()],
    'in another company' => [fn () => workIn(Tenant::factory()->create())],
]);

it('keeps a pending for the configured seconds', function (): void {
    config(['signatures.pending_seconds' => 120]);
    $pending = $this->signing->beginWithWorkerKey($this->document, $this->ana->id, $this->stroke);
    $answer = $this->phone->get($pending->options, $this->ana->id);
    $this->travel(90)->seconds();
    $this->mock(WorkerSignatures::class)->shouldReceive('verifyBound')->once()->andReturnNull();

    expect(resolve(DocumentSignatures::class)->complete($pending->id, $answer, $this->apply)->status)->toBe('unverified');
});

it('a document that changed in between is refused and nothing is written', function (Closure $change): void {
    $pending = $this->signing->beginWithWorkerKey($this->document, $this->ana->id, $this->stroke);
    $answer = $this->phone->get($pending->options, $this->ana->id);
    $change($this->source);

    $result = $this->signing->complete($pending->id, $answer, $this->apply);

    expect($result->status)->toBe('changed')
        ->and($result->signatureId)->toBeNull()
        ->and(Signature::query()->count())->toBe(0)
        ->and($this->source->acknowledged)->toBe([]);
})->with([
    'another text' => [fn (FakeSignableSource $source) => $source->text = 'Otra versión de la política.'],
    'no longer asked of her' => [fn (FakeSignableSource $source) => $source->askedOf = (string) Str::uuid()],
]);

it('refuses a document whose file changed in between', function (): void {
    $document = new SignableDocument(FakeSignableSource::KIND, 'policy-1', 'Política de prevención', $this->source->text, str_repeat('f', 64), true, true, null, '/me');

    expect(signWith($this, $this->phone, $document)[0]->status)->toBe('changed');
});

it('refuses a document of a kind no module hands out', function (): void {
    $document = new SignableDocument('nobody.policy', 'policy-1', 'Política de prevención', $this->source->text, null, true, true, null, '/me');

    expect(signWith($this, $this->phone, $document)[0]->status)->toBe('changed');
});

it('apply returning false leaves no acta', function (): void {
    Log::spy();
    $this->source->accepts = false;

    [$result] = signWith($this, $this->phone);

    expect($result->status)->toBe('changed')
        ->and($result->signatureId)->toBeNull()
        ->and(Signature::query()->count())->toBe(0);
    Log::shouldNotHaveReceived('info');
});

it('a key signature without a stroke («No puedo trazar») records the acta with stroke null', function (): void {
    [$result] = signWith($this, $this->phone, withStroke: false);

    $signature = Signature::query()->findOrFail($result->signatureId);
    expect($result->status)->toBe('signed')
        ->and($signature->stroke)->toBeNull()
        ->and($signature->stroke_sha256)->toBeNull()
        ->and($signature->manifest_sha256)->toBe(Manifest::hex($this->tenant->id, $this->signer, 'Ana López', $this->document, null, $signature->id));
});

it('a stroke on a document without stroke (withStroke false) is refused', function (): void {
    $this->source->withStroke = false;
    $document = $this->source->find(FakeSignableSource::KIND, 'policy-1', $this->signer);

    expect(fn () => $this->signing->beginWithWorkerKey($document, $this->ana->id, $this->stroke))->toThrow(InvalidArgumentException::class);
    expect(signWith($this, $this->phone, $document, withStroke: false)[0]->status)->toBe('signed');
});

it('refuses someone outside the company', function (): void {
    $stranger = EmployeeFactory::new()->create();

    expect(fn () => $this->signing->beginWithWorkerKey($this->document, $stranger->id, $this->stroke))->toThrow(InvalidArgumentException::class);
});

it('a person whose profile is still incomplete signs under their name', function (): void {
    $this->ana->update(['area_id' => null, 'job_title' => null, 'gender' => null, 'work_center_id' => null]);

    [$result] = signWith($this, $this->phone);

    expect($result->status)->toBe('signed')
        ->and(Signature::query()->findOrFail($result->signatureId)->signer_name)->toBe('Ana López');
});

it('freezes the name of that moment', function (): void {
    $pending = $this->signing->beginWithWorkerKey($this->document, $this->ana->id, $this->stroke);
    $answer = $this->phone->get($pending->options, $this->ana->id);
    $this->ana->update(['name' => 'Ana López Ruiz']);

    $result = $this->signing->complete($pending->id, $answer, $this->apply);

    expect(Signature::query()->findOrFail($result->signatureId)->signer_name)->toBe('Ana López');
});

it('the answer is part of the signed text', function (): void {
    $accepted = $this->source->find(FakeSignableSource::KIND, 'policy-1', $this->signer, ['decision' => 'accept']);

    [$result] = signWith($this, $this->phone, $accepted);

    expect($result->status)->toBe('signed')
        ->and(Signature::query()->findOrFail($result->signatureId)->text)->toContain('"decision":"accept"');

    // The text of «accept» with the answer «reject»: the module, asked again with that answer, gives another text.
    $mismatched = new SignableDocument($accepted->kind, $accepted->reference, $accepted->title, $accepted->text, null, true, true, null, '/me', ['decision' => 'reject']);

    expect(signWith($this, $this->phone, $mismatched)[0]->status)->toBe('changed')
        ->and(Signature::query()->count())->toBe(1);
});

it('keeps the document encrypted in the cache while the signature waits', function (): void {
    $pending = $this->signing->beginWithWorkerKey($this->document, $this->ana->id, $this->stroke);

    expect(Cache::get('signatures:pending:'.$this->tenant->id.':'.hash('sha256', $pending->id)))->toBeString()
        ->not->toContain('Recibí')
        ->not->toContain('Ana López');
});

it('takes nothing but a pending it wrote', function (Closure $bend): void {
    $pending = $this->signing->beginWithWorkerKey($this->document, $this->ana->id, $this->stroke);
    $answer = $this->phone->get($pending->options, $this->ana->id);
    $key = 'signatures:pending:'.$this->tenant->id.':'.hash('sha256', $pending->id);
    Cache::put($key, $bend(json_decode(Crypt::decryptString(Cache::get($key)), true)), 60);
    $this->mock(WorkerSignatures::class)->shouldNotReceive('verifyBound');

    expect(resolve(DocumentSignatures::class)->complete($pending->id, $answer, $this->apply)->status)->toBe('unverified');
})->with([
    'not encrypted' => [fn (array $data): string => json_encode($data)],
    'not JSON' => [fn (): string => Crypt::encryptString('{')],
    'no document' => [fn (array $data): string => Crypt::encryptString(json_encode([...$data, 'document' => null]))],
    'a person of another type' => [fn (array $data): string => Crypt::encryptString(json_encode([...$data, 'employee' => 5]))],
    'no name' => [fn (array $data): string => Crypt::encryptString(json_encode([...$data, 'name' => null]))],
    'an acta id of another type' => [fn (array $data): string => Crypt::encryptString(json_encode([...$data, 'signature' => 7]))],
    'a broken stroke' => [fn (array $data): string => Crypt::encryptString(json_encode([...$data, 'stroke' => ['w' => 1]]))],
    'a text of another type' => [fn (array $data): string => Crypt::encryptString(json_encode([...$data, 'document' => [...$data['document'], 'text' => 5]]))],
    'a flag of another type' => [fn (array $data): string => Crypt::encryptString(json_encode([...$data, 'document' => [...$data['document'], 'onTablet' => 'yes']]))],
    'a file hash of another type' => [fn (array $data): string => Crypt::encryptString(json_encode([...$data, 'document' => [...$data['document'], 'fileSha256' => 5]]))],
    'an answer of another type' => [fn (array $data): string => Crypt::encryptString(json_encode([...$data, 'document' => [...$data['document'], 'answer' => 'yes']]))],
]);

it('gives apply the document that was signed, as it was frozen', function (): void {
    $accepted = $this->source->find(FakeSignableSource::KIND, 'policy-1', $this->signer, ['decision' => 'accept']);
    $pending = $this->signing->beginWithWorkerKey($accepted, $this->ana->id, $this->stroke);
    $received = [];

    $result = $this->signing->complete($pending->id, $this->phone->get($pending->options, $this->ana->id), function (string $id, SignableDocument $frozen) use (&$received): bool {
        $received = [$id, $frozen];

        return true;
    });

    expect($received)->toEqual([$result->signatureId, $accepted]);
});

it('fails when two modules hand out the same kind, rather than ask one of them', function (): void {
    app()->instance('signatures.another-source', new FakeSignableSource);
    app()->tag(['signatures.another-source'], SignableSource::TAG);
    $pending = $this->signing->beginWithWorkerKey($this->document, $this->ana->id, $this->stroke);

    expect(fn () => $this->signing->complete($pending->id, $this->phone->get($pending->options, $this->ana->id), $this->apply))
        ->toThrow(LogicException::class, 'test.policy');
    expect(Signature::query()->count())->toBe(0);
});
