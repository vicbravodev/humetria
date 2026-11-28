<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\StageTransition;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The candidate withdraws an active application from their personal link: it stays in its stage, withdrawn, and the
 * history keeps the move as theirs, in the same stage (a withdrawal goes to no other stage). False when it was no longer
 * active: one conditional UPDATE, so a double click withdraws once.
 */
final readonly class WithdrawApplication
{
    public function handle(Application $application): bool
    {
        $withdrawn = DB::transaction(function () use ($application): bool {
            $now = CarbonImmutable::now();

            if (Application::query()->whereKey($application->id)->where('disposition', Disposition::Active)
                ->update(['disposition' => Disposition::Withdrawn, 'disposed_at' => $now, 'disposed_by_user_id' => null]) !== 1) {
                return false;
            }

            $type = PipelineStage::query()->whereKey($application->pipeline_stage_id)->valueOrFail('type');

            StageTransition::query()->create([
                'tenant_id' => $application->tenant_id, 'vacancy_id' => $application->vacancy_id, 'application_id' => $application->id,
                'event' => TransitionEvent::Withdrawn, 'from_type' => $type, 'to_type' => $type,
                'from_stage_id' => $application->pipeline_stage_id, 'to_stage_id' => $application->pipeline_stage_id, 'source_id' => $application->source_id, 'actor_key' => 'candidate', 'occurred_at' => $now,
            ]);

            return true;
        });

        if ($withdrawn) {
            Log::info('recruitment.application_withdrawn', ['application_id' => $application->id, 'vacancy_id' => $application->vacancy_id]);
        }

        return $withdrawn;
    }
}
