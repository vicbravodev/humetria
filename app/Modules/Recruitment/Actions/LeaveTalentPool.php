<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * «Salir de la bolsa de talento» from the personal link (C-08, LFPDPPP art. 8): every valid consent to the talent pool is
 * revoked at once, with no step of RH, so the retention (Support\Retention) counts only the company's period again. The
 * rows stay as history; the audit says it happened, about whom, and nothing else.
 */
final readonly class LeaveTalentPool
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(Candidate $candidate): void
    {
        DB::transaction(function () use ($candidate): void {
            $left = CandidateConsent::query()->where('candidate_id', $candidate->id)->where('purpose', ConsentPurpose::TalentPool)->whereNull('revoked_at')
                ->update(['revoked_at' => CarbonImmutable::now()]);

            if ($left === 0) {
                return;
            }

            $this->audit->handle('recruitment.talent_pool_left', $candidate);
            Log::info('recruitment.talent_pool_left', ['candidate_id' => $candidate->id]);
        });
    }
}
