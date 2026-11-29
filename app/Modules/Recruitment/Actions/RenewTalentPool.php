<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The candidate renews, from their personal link, their consent to keep their data in the talent pool: a new consent of the
 * current notice, from now, so its clock (Support\Retention) and its reminder start again; the earlier rows stay as history.
 * Whoever has no valid consent to the talent pool renews nothing: joining it is a choice of the application form.
 */
final readonly class RenewTalentPool
{
    public function handle(Candidate $candidate): void
    {
        DB::transaction(function () use ($candidate): void {
            Candidate::query()->whereKey($candidate->id)->lockForUpdate()->first();
            $pool = CandidateConsent::query()->where('candidate_id', $candidate->id)->where('purpose', ConsentPurpose::TalentPool)->whereNull('revoked_at');

            if (! $pool->exists()) {
                return;
            }

            CandidateConsent::query()->create([
                'tenant_id' => $candidate->tenant_id, 'candidate_id' => $candidate->id, 'purpose' => ConsentPurpose::TalentPool,
                'notice_version' => RecruitmentSetting::query()->firstOrFail()->privacy_notice_version, 'given_at' => CarbonImmutable::now(),
            ]);

            Log::info('recruitment.talent_pool_renewed', ['candidate_id' => $candidate->id]);
        });
    }
}
