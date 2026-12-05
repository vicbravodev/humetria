<?php

declare(strict_types=1);

use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Signatures\SignatureFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * The acta is evidence: once written it never changes nor goes away, except the demo company's, which its reset wipes.
 */

it('cannot be updated, deleted nor truncated', function (string $sql): void {
    $id = SignatureFactory::new()->createOne()->id;

    expect(fn () => DB::transaction(fn (): int => DB::affectingStatement($sql, str_contains($sql, '?') ? [$id] : [])))
        ->toThrow(QueryException::class, 'signatures is insert-only');
    expect(DB::table('signatures')->where('id', $id)->value('title'))->toBe('Política de prevención de riesgos psicosociales');
})->with([
    'update' => ["update signatures set title = 'Otra' where id = ?"],
    'delete' => ['delete from signatures where id = ?'],
    'truncate' => ['truncate signatures'],
]);

it('lets the demo company\'s signature be deleted', function (): void {
    $signature = SignatureFactory::new()->createOne();
    becomeDemo($signature->tenant_id);

    DB::table('signatures')->where('id', $signature->id)->delete();

    expect(DB::table('signatures')->where('id', $signature->id)->exists())->toBeFalse();
});

it('has a random UUID v4 for its id', function (): void {
    $id = SignatureFactory::new()->createOne()->id;

    expect(Str::isUuid($id))->toBeTrue()
        ->and($id[14])->toBe('4');
});

it('keeps its text encrypted at rest', function (): void {
    $tenant = Tenant::factory()->create();
    workIn($tenant);
    $signature = SignatureFactory::new()->createOne(['tenant_id' => $tenant->id, 'text' => 'Recibí la política y la leí completa.']);

    expect(DB::table('signatures')->where('id', $signature->id)->value('text'))->not->toContain('Recibí')
        ->and($signature->fresh()?->text)->toBe('Recibí la política y la leí completa.');
});

it('reads back its stroke, assertion and method', function (): void {
    $tenant = Tenant::factory()->create();
    workIn($tenant);
    $signature = SignatureFactory::new()->createOne(['tenant_id' => $tenant->id])->fresh();

    expect($signature?->method)->toBe(SignatureMethod::WorkerKey)
        ->and(Stroke::fromInput($signature?->stroke)?->toArray())->toBe(['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10]]]])
        ->and($signature?->assertion)->toBeArray()->not->toBeEmpty()
        ->and($signature?->signed_at)->not->toBeNull();
});

it('does not let the company A read the signatures of B', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    workIn($b);
    $signature = SignatureFactory::new()->createOne(['tenant_id' => $b->id]);

    workIn($a);

    expect(Signature::query()->count())->toBe(0)
        ->and(Signature::query()->find($signature->id))->toBeNull();
});

it('keeps a badge acta and a key acta whole', function (): void {
    expect(SignatureFactory::new()->badge()->createOne()->badge_id)->not->toBeNull()
        ->and(SignatureFactory::new()->account()->createOne()->signer_user_id)->not->toBeNull();
});

it('refuses an acta that breaks its rules', function (Closure $attributes, string $constraint): void {
    expect(fn () => DB::transaction(fn () => SignatureFactory::new()->createOne($attributes())))
        ->toThrow(QueryException::class, $constraint);
})->with([
    'two signers' => [fn (): array => ['signer_user_id' => 1], 'signatures_one_signer'],
    'no signer' => [fn (): array => ['signer_employee_id' => null], 'signatures_one_signer'],
    'a badge with an assertion' => [fn (): array => ['method' => 'badge', 'badge_id' => Str::uuid()->toString()], 'signatures_evidence_matches_method'],
    'a badge without its badge' => [fn (): array => ['method' => 'badge', 'assertion' => null, 'key_public_key' => null], 'signatures_evidence_matches_method'],
    'a key with a badge' => [fn (): array => ['badge_id' => Str::uuid()->toString()], 'signatures_evidence_matches_method'],
    'a key without its assertion' => [fn (): array => ['assertion' => null], 'signatures_evidence_matches_method'],
    'a key without its public key' => [fn (): array => ['key_public_key' => null], 'signatures_evidence_matches_method'],
    'a repeated verification code' => [fn (): array => ['verification_code' => SignatureFactory::new()->createOne()->verification_code], 'signatures_verification_code_unique'],
]);

it('refuses a method it does not know', function (): void {
    $row = (array) DB::table('signatures')->where('id', SignatureFactory::new()->createOne()->id)->first();

    expect(fn () => DB::transaction(fn () => DB::table('signatures')->insert([...$row, 'id' => Str::uuid()->toString(), 'verification_code' => 'OTRO', 'method' => 'password'])))
        ->toThrow(QueryException::class, 'signatures_method_known');
});
