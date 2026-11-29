<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Jobs\NotifyJobIndex;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Closes a vacancy for good, with its reason: the openings still open are cancelled (the filled ones stay), it goes to
 * the audit trail, and every application still in its process ends `closed`, in its stage, with a «vacancy closed» step
 * in its history (I1): from then the retention of those candidates runs. Nobody is emailed; RH that wants them told
 * rejects them in bulk, with the rejection email, before closing.
 */
final readonly class CloseVacancy
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(Vacancy $vacancy, string $reason, int $by): void
    {
        if ($vacancy->status === VacancyStatus::Closed) {
            throw ValidationException::withMessages(['vacancy' => 'Esta vacante ya está cerrada.']);
        }

        DB::transaction(function () use ($vacancy, $reason, $by): void {
            // The vacancy row first, before any application, as HireApplicant takes it: a close and a hire never cross.
            if (Vacancy::query()->whereKey($vacancy->id)->lockForUpdate()->value('status') === VacancyStatus::Closed->value) {
                throw ValidationException::withMessages(['vacancy' => 'Esta vacante ya está cerrada.']);
            }

            $now = now();
            $vacancy->update(['status' => VacancyStatus::Closed, 'closed_at' => $now, 'close_reason' => $reason]);
            VacancyOpening::query()->where('vacancy_id', $vacancy->id)->where('status', 'open')->update(['status' => 'cancelled', 'closed_at' => $now]);
            $this->endApplications($vacancy, $by, $now);
            $this->audit->handle('recruitment.vacancy_closed', $vacancy, ['reason' => $reason]);
        });

        NotifyJobIndex::for($vacancy, published: false);

        Log::info('recruitment.vacancy_closed', ['vacancy_id' => $vacancy->id, 'by' => $by]);
    }

    /** The applications still in process end `closed` where they stood, locked in id order as every bulk change locks them. */
    private function endApplications(Vacancy $vacancy, int $by, CarbonInterface $now): void
    {
        $applications = Application::query()->where('vacancy_id', $vacancy->id)->where('disposition', Disposition::Active)
            ->orderBy('id')->lockForUpdate()->get(['id', 'pipeline_stage_id', 'source_id']);
        $types = PipelineStage::query()->where('vacancy_id', $vacancy->id)->pluck('type', 'id');

        Application::query()->whereIn('id', $applications->pluck('id'))->update(['disposition' => Disposition::Closed, 'disposed_at' => $now, 'disposed_by_user_id' => $by]);

        foreach ($applications as $application) {
            $type = $types[$application->pipeline_stage_id];
            StageTransition::query()->create([
                'tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'application_id' => $application->id,
                'event' => TransitionEvent::Closed, 'from_type' => $type, 'to_type' => $type,
                'from_stage_id' => $application->pipeline_stage_id, 'to_stage_id' => $application->pipeline_stage_id, 'source_id' => $application->source_id, 'actor_key' => "user:{$by}", 'occurred_at' => $now,
            ]);
        }
    }
}
