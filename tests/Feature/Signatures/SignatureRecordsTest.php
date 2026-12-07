<?php

declare(strict_types=1);

use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Signatures\Data\SignatureSummary;
use App\Modules\Signatures\Support\EloquentSignatureRecords;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Factories\Signatures\SignatureFactory;
use Illuminate\Support\Str;

mutates(EloquentSignatureRecords::class, SignatureFolio::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
});

it('summarizes each acta asked for, by id, in Mexico\'s time', function (): void {
    $key = SignatureFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'id' => 'a1b2c3d4-0000-4000-8000-00000000abcd', 'signer_name' => 'Ana López', 'verification_code' => 'k3y', 'signed_at' => CarbonImmutable::parse('2026-12-05 18:30:00', 'UTC')]);
    $badge = SignatureFactory::new()->badge()->createOne(['tenant_id' => $this->tenant->id, 'signer_name' => 'Bruno Díaz', 'verification_code' => 'b4dge', 'signed_at' => CarbonImmutable::parse('2026-12-05 03:05:00', 'UTC')]);
    SignatureFactory::new()->createOne(['tenant_id' => $this->tenant->id]);

    $summaries = resolve(SignatureRecords::class)->summaries([$key->id, $badge->id]);

    expect($summaries)->toEqual([
        $key->id => new SignatureSummary($key->id, 'ACT-2026-0000ABCD', 'Ana López', '05/12/2026 12:30', 'Firmado con su llave', 'k3y'),
        $badge->id => new SignatureSummary($badge->id, SignatureFolio::of($badge), 'Bruno Díaz', '04/12/2026 21:05', 'Firmado en la tableta', 'b4dge'),
    ]);
});

it('leaves out ids of no acta of the company', function (): void {
    $other = Tenant::factory()->create();
    $theirs = SignatureFactory::new()->createOne(['tenant_id' => $other->id]);

    expect(resolve(SignatureRecords::class)->summaries([$theirs->id, Str::uuid()->toString()]))->toBe([])
        ->and(resolve(SignatureRecords::class)->summaries([]))->toBe([]);
});

it('takes the folio\'s year in Mexico\'s time', function (): void {
    $signature = SignatureFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'id' => 'a1b2c3d4-0000-4000-8000-0000000000ff', 'signed_at' => CarbonImmutable::parse('2027-01-01 03:00:00', 'UTC')]);

    expect(SignatureFolio::of($signature))->toBe('ACT-2026-000000FF');
});
