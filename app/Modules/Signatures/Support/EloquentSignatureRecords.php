<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Signatures\Data\SignatureSummary;
use App\Modules\Signatures\Models\Signature;

final readonly class EloquentSignatureRecords implements SignatureRecords
{
    public function summaries(array $ids): array
    {
        return Signature::query()
            ->whereIn('id', $ids)
            ->get(['id', 'signer_name', 'method', 'verification_code', 'signed_at'])
            ->mapWithKeys(fn (Signature $signature): array => [$signature->id => new SignatureSummary(
                $signature->id,
                SignatureFolio::of($signature),
                $signature->signer_name,
                $signature->signed_at->setTimezone(config()->string('app.display_timezone'))->format('d/m/Y H:i'),
                $signature->method->label(),
                $signature->verification_code,
            )])
            ->all();
    }
}
