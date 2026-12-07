<?php

declare(strict_types=1);

use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Enums\EvidenceLevel;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\Manifest;
use App\Modules\Signatures\Support\Signing;
use App\Modules\Signatures\Support\StoredAssertion;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\WorkerAccess\WorkerBadgeFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Support\FakeSignableSource;

mutates(Signing::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);
    $this->badgeId = WorkerBadgeFactory::new()->withPin()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id])->id;

    $this->source = new FakeSignableSource;
    app()->instance(FakeSignableSource::class, $this->source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);

    $this->signer = Signer::person($this->ana->id);
    $this->document = $this->source->find(FakeSignableSource::KIND, 'policy-1', $this->signer);
    $this->stroke = Stroke::fromInput(['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10], [20, 5]]]]);
    $this->signing = resolve(DocumentSignatures::class);
    $this->apply = fn (string $id, SignableDocument $frozen): bool => $this->source->signed($frozen, $this->signer, $id);
});

it('a badge acta is Medium and keeps the badge id, no assertion', function (): void {
    Log::spy();

    $result = $this->signing->signWithBadge($this->document, $this->badgeId, $this->ana->id, $this->stroke, $this->apply);

    expect($result->status)->toBe('signed');
    $signature = Signature::query()->findOrFail($result->signatureId);

    expect($signature->method)->toBe(SignatureMethod::Badge)
        ->and($signature->method->level())->toBe(EvidenceLevel::Medium)
        ->and($signature->only(['signer_employee_id', 'signer_user_id', 'signer_name', 'badge_id', 'assertion', 'key_credential_id', 'key_public_key', 'key_user_handle', 'key_rp_id', 'key_origin']))->toBe([
            'signer_employee_id' => $this->ana->id,
            'signer_user_id' => null,
            'signer_name' => 'Ana López',
            'badge_id' => $this->badgeId,
            'assertion' => null,
            'key_credential_id' => null,
            'key_public_key' => null,
            'key_user_handle' => null,
            'key_rp_id' => null,
            'key_origin' => null,
        ])
        ->and($signature->stroke_sha256)->toBe($this->stroke->sha256())
        ->and($signature->manifest_sha256)->toBe(Manifest::hex($this->tenant->id, $this->signer, 'Ana López', $this->document, $this->stroke, $signature->id))
        ->and($this->source->acknowledged)->toBe([['policy-1', $signature->id]])
        ->and(StoredAssertion::holds($signature))->toBeTrue();

    Log::shouldHaveReceived('info')->with('signatures.recorded', ['signature_id' => $signature->id, 'kind' => FakeSignableSource::KIND, 'method' => 'badge'])->once();
});

it('a person whose profile is still incomplete signs at the tablet under their name', function (): void {
    $this->ana->update(['area_id' => null, 'job_title' => null, 'gender' => null, 'work_center_id' => null]);

    $result = $this->signing->signWithBadge($this->document, $this->badgeId, $this->ana->id, $this->stroke, $this->apply);

    expect($result->status)->toBe('signed')
        ->and(Signature::query()->findOrFail($result->signatureId)->signer_name)->toBe('Ana López');
});

it('a badge acta whose document changed in between is refused', function (): void {
    $this->source->text = 'Otra versión de la política.';

    $result = $this->signing->signWithBadge($this->document, $this->badgeId, $this->ana->id, $this->stroke, $this->apply);

    expect($result->status)->toBe('changed')
        ->and($result->signatureId)->toBeNull()
        ->and(Signature::query()->count())->toBe(0)
        ->and($this->source->acknowledged)->toBe([]);
});

it('apply returning false leaves no badge acta', function (): void {
    $this->source->accepts = false;

    expect($this->signing->signWithBadge($this->document, $this->badgeId, $this->ana->id, $this->stroke, $this->apply)->status)->toBe('changed')
        ->and(Signature::query()->count())->toBe(0);
});

it('refuses on the tablet a document not signed there, one without a stroke, or someone outside the company', function (Closure $bend): void {
    $employeeId = $bend($this);

    expect(fn () => $this->signing->signWithBadge($this->document, $this->badgeId, $employeeId, $this->stroke, $this->apply))->toThrow(InvalidArgumentException::class);
    expect(Signature::query()->count())->toBe(0);
})->with([
    'not on the tablet' => [function (object $test): string {
        $test->document = new SignableDocument(FakeSignableSource::KIND, 'policy-1', 'Contrato', $test->source->text, null, true, false, null, '/me');

        return $test->ana->id;
    }],
    'without a stroke' => [function (object $test): string {
        $test->source->withStroke = false;
        $test->document = $test->source->find(FakeSignableSource::KIND, 'policy-1', $test->signer);

        return $test->ana->id;
    }],
    'outside the company' => [fn (): string => EmployeeFactory::new()->create()->id],
    'a person whose roster never gave a name' => [function (object $test): string {
        $test->ana->update(['name' => null, 'employee_number' => 'E-0001']);

        return $test->ana->id;
    }],
]);

it('refuses a badge that is not the person\'s, still in use, before asking the module', function (Closure $badge): void {
    $badgeId = $badge($this);

    $result = $this->signing->signWithBadge($this->document, $badgeId, $this->ana->id, $this->stroke, $this->apply);

    expect($result->status)->toBe('unverified')
        ->and($result->signatureId)->toBeNull()
        ->and(Signature::query()->count())->toBe(0)
        ->and($this->source->acknowledged)->toBe([]);
})->with([
    'another person\'s badge' => [fn (object $test): string => WorkerBadgeFactory::new()->withPin()->create([
        'tenant_id' => $test->tenant->id,
        'employee_id' => EmployeeFactory::new()->create(['tenant_id' => $test->tenant->id])->id,
    ])->id],
    'a revoked badge' => [fn (object $test): string => WorkerBadgeFactory::new()->withPin()->revoked()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id])->id],
    'an unknown badge' => [fn (): string => Str::uuid()->toString()],
    'a malformed badge id' => [fn (): string => 'not-a-badge'],
]);
