<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Signatures\Data\SignatureCounts;
use App\Modules\Signatures\Data\SignatureSummary;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use Illuminate\Support\Str;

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

    public function counts(): SignatureCounts
    {
        $signed = [];
        // One query, grouped in the database: the weeks alone leave an acta per person and week.
        $buckets = Signature::query()->toBase()->selectRaw("split_part(kind, '.', 1) || ' ' || method as bucket, count(*) as total")->groupBy('bucket')->pluck('total', 'bucket');

        foreach ($buckets as $bucket => $total) {
            [$module, $method] = explode(' ', (string) $bucket, 2);
            $signed[$module] ??= ['strong' => 0, 'medium' => 0];
            $signed[$module][SignatureMethod::from($method)->level()->value] += is_int($total) ? $total : 0;
        }

        $pending = [];

        foreach (app()->tagged(SignableSource::TAG) as $source) {
            if ($source instanceof SignableSource && ($count = $source->pendingCount()) > 0) {
                $module = Str::before($source->kinds()[0] ?? '', '.');
                $pending[$module] = ($pending[$module] ?? 0) + $count;
            }
        }

        ksort($signed);
        ksort($pending);

        return new SignatureCounts($signed, $pending);
    }
}
