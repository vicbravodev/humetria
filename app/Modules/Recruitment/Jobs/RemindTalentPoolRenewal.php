<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Support\Retention;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Each day, asks whoever let the company keep their data in its talent pool to renew it, 30 days before it ends, once per
 * consent (it keeps when it was reminded). Not for a company that stopped Reclutamiento: their link would not open.
 */
final class RemindTalentPoolRenewal implements ShouldQueue
{
    use Queueable;

    public function handle(Retention $retention): void
    {
        $reminded = $retention->inEachCompany(function (RecruitmentSetting $setting, string $tenantId) use ($retention): int {
            $count = 0;

            foreach ($retention->renewable($setting)->get() as $consent) {
                if (CandidateConsent::query()->whereKey($consent->id)->whereNull('renewal_reminded_at')->update(['renewal_reminded_at' => CarbonImmutable::now()]) === 1) {
                    SendTalentPoolRenewal::dispatch($tenantId, $consent->candidate_id);
                    $count++;
                }
            }

            return $count;
        }, skipStopped: true);

        Log::info('recruitment.talent_pool_reminded', ['reminded' => $reminded]);
    }
}
