<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Jobs\SendRejection;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\RejectionReason;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * RH rejects the active applications of one vacancy at once, with a reason of the company's catalog: each keeps the
 * reason, when and who, stays in its stage, and its history keeps the move. The candidates are told after the company's
 * delay (rejection_delay_hours), so a rejection undone meanwhile sends nothing. Those already out of the process (rejected,
 * withdrawn, hired) are left as they are. It goes to the audit trail.
 */
final readonly class RejectApplications
{
    public function __construct(private RecordAudit $audit) {}

    /**
     * @param  list<string>  $applicationIds
     * @return int how many it rejected
     *
     * @throws ValidationException on `reason_id` when the reason is archived or of no catalog of the company.
     */
    public function handle(Vacancy $vacancy, array $applicationIds, string $reasonId, int $by): int
    {
        $reason = RejectionReason::query()->whereNull('archived_at')->find($reasonId)
            ?? throw ValidationException::withMessages(['reason_id' => 'Elige un motivo del catálogo.']);
        // To the second, as the database keeps it: the email compares it when it runs.
        $now = CarbonImmutable::now()->startOfSecond();

        $rejected = DB::transaction(function () use ($vacancy, $applicationIds, $reason, $by, $now): array {
            $applications = Application::query()->where('vacancy_id', $vacancy->id)->whereIn('id', $applicationIds)
                // In id order, as every bulk change locks them: two at once never wait on each other.
                ->where('disposition', Disposition::Active)->orderBy('id')->lockForUpdate()->get(['id', 'pipeline_stage_id', 'source_id']);
            $types = PipelineStage::query()->where('vacancy_id', $vacancy->id)->pluck('type', 'id');
            $ids = $applications->map(fn (Application $application): string => $application->id)->values()->all();

            Application::query()->whereIn('id', $ids)->update([
                'disposition' => Disposition::Rejected, 'rejection_reason_id' => $reason->id, 'disposed_at' => $now, 'disposed_by_user_id' => $by,
            ]);

            foreach ($applications as $application) {
                $type = $types[$application->pipeline_stage_id];
                StageTransition::query()->create([
                    'tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'application_id' => $application->id,
                    'event' => TransitionEvent::Rejected, 'from_type' => $type, 'to_type' => $type,
                    'from_stage_id' => $application->pipeline_stage_id, 'to_stage_id' => $application->pipeline_stage_id, 'source_id' => $application->source_id, 'actor_key' => "user:{$by}", 'occurred_at' => $now,
                ]);
            }

            if ($ids !== []) {
                $this->audit->handle('recruitment.applications_rejected', $vacancy, ['count' => count($ids), 'reason_id' => $reason->id]);
            }

            return $ids;
        });

        $delay = $now->addHours(RecruitmentSetting::query()->firstOrFail()->rejection_delay_hours);

        foreach ($rejected as $id) {
            SendRejection::dispatch($vacancy->tenant_id, $id, $now->toIso8601ZuluString())->delay($delay);
        }

        Log::info('recruitment.applications_rejected', ['vacancy_id' => $vacancy->id, 'count' => count($rejected), 'reason_id' => $reason->id, 'by' => $by]);

        return count($rejected);
    }
}
