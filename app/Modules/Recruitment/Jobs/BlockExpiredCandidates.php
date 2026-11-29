<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Support\Retention;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Each day, blocks the candidates whose clock ended (Support\Retention): out of every list, search and link, and nobody opens
 * their CV. One update per company: running it again blocks nobody twice.
 */
final class BlockExpiredCandidates implements ShouldQueue
{
    use Queueable;

    public function handle(Retention $retention): void
    {
        $blocked = $retention->inEachCompany(fn (RecruitmentSetting $setting): int => $retention->expired($setting)->update(['blocked_at' => CarbonImmutable::now()]));

        Log::info('recruitment.candidates_blocked', ['blocked' => $blocked]);
    }
}
