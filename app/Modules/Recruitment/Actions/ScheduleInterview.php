<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Jobs\SendInterviewInvitation;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\VacancyInterviewer;
use App\Modules\Recruitment\Support\InterviewData;
use App\Modules\Recruitment\Support\VacancyTeam;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Schedules an interview of an application still in the process, in an interview stage of its vacancy, with interviewers
 * of the team of that vacancy who may still interview (a member who reviews candidates, or an employee RH keeps as hiring
 * manager). The candidate and each interviewer get the invitation with its .ics, each by their own job.
 */
final readonly class ScheduleInterview
{
    /** Why an interview may not be set, or moved, for this application. */
    public const string NOT_SCHEDULABLE = 'Elige una etapa de entrevista de una postulación en proceso.';

    public function __construct(private VacancyTeam $team) {}

    /**
     * @throws ValidationException on `stage_id` or `interviewers` when the interview may not be scheduled so.
     */
    public function handle(Application $application, InterviewData $data, int $by): Interview
    {
        $stage = PipelineStage::query()->where('vacancy_id', $application->vacancy_id)->where('type', StageType::Interview)->find($data->stageId);

        if ($stage === null || $application->disposition !== Disposition::Active) {
            throw ValidationException::withMessages(['stage_id' => self::NOT_SCHEDULABLE]);
        }

        $keys = array_values(array_unique($data->interviewerKeys));
        $allowed = array_intersect(
            VacancyInterviewer::query()->where('vacancy_id', $application->vacancy_id)->get()->map(fn (VacancyInterviewer $member): string => $member->interviewer_key)->all(),
            array_column($this->team->interviewers(), 'value'),
        );

        if ($keys === [] || array_diff($keys, $allowed) !== []) {
            throw ValidationException::withMessages(['interviewers' => 'Elige entrevistadores del equipo de la vacante.']);
        }

        $interview = DB::transaction(function () use ($application, $stage, $data, $keys): Interview {
            $interview = Interview::query()->create([
                'tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'pipeline_stage_id' => $stage->id,
                'starts_at' => $data->slot->startsAt, 'ends_at' => $data->slot->endsAt,
                'location' => $data->slot->location, 'meeting_url' => $data->slot->meetingUrl,
            ]);

            foreach ($keys as $key) {
                InterviewInterviewer::query()->create(['tenant_id' => $interview->tenant_id, 'interview_id' => $interview->id, 'interviewer_key' => $key]);
            }

            return $interview;
        });

        Log::info('recruitment.interview_scheduled', ['interview_id' => $interview->id, 'application_id' => $application->id, 'interviewers' => count($keys), 'by' => $by]);
        SendInterviewInvitation::toEveryone($interview, $keys, $by);

        return $interview;
    }
}
