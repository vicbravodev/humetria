<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Support\ScorecardData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The scorecard of one interviewer of an interview (`user:{id}` from the panel, `employee:{uuid}` from the portal): every
 * question of the kit of its stage scored 1 to 4, no other, and the overall call. One per interviewer and interview, fixed
 * once sent, and never of a cancelled interview; the interview is locked while it is written, so two sends at once leave one
 * and a cancellation at the same time goes first or not at all. The log says only that it came.
 */
final readonly class SubmitScorecard
{
    /**
     * @throws ValidationException on `interviewer`, `scores`, `scores.{question}` or `recommendation`.
     */
    public function handle(Interview $interview, string $interviewerKey, ScorecardData $data): Scorecard
    {
        if (! InterviewInterviewer::query()->where('interview_id', $interview->id)->where('interviewer_key', $interviewerKey)->exists()) {
            throw ValidationException::withMessages(['interviewer' => 'Solo quien entrevista da esta evaluación.']);
        }

        $questions = KitQuestion::query()->whereIn('interview_kit_id', InterviewKit::query()->select('id')->where('pipeline_stage_id', $interview->pipeline_stage_id))
            ->get(['id'])->map(fn (KitQuestion $question): string => $question->id)->all();
        $missing = array_diff($questions, array_keys($data->scores));

        if ($missing !== []) {
            throw ValidationException::withMessages(array_fill_keys(array_map(fn (string $id): string => "scores.{$id}", $missing), 'Falta calificar esta pregunta.'));
        }

        if (array_diff(array_keys($data->scores), $questions) !== []) {
            throw ValidationException::withMessages(['scores' => 'Califica solo las preguntas del kit de esta entrevista.']);
        }

        $card = DB::transaction(function () use ($interview, $interviewerKey, $data): Scorecard {
            if (Interview::query()->whereKey($interview->id)->lockForUpdate()->value('cancelled_at') !== null) {
                throw ValidationException::withMessages(['recommendation' => 'Esta entrevista se canceló.']);
            }

            if (Scorecard::query()->where('interview_id', $interview->id)->where('interviewer_key', $interviewerKey)->exists()) {
                throw ValidationException::withMessages(['recommendation' => 'Esta evaluación ya se envió y queda fija.']);
            }

            return Scorecard::query()->create([
                'tenant_id' => $interview->tenant_id, 'interview_id' => $interview->id, 'interviewer_key' => $interviewerKey,
                'scores' => $data->scores, 'recommendation' => $data->recommendation, 'notes' => $data->notes, 'submitted_at' => CarbonImmutable::now(),
            ]);
        });

        Log::info('recruitment.scorecard_submitted', ['scorecard_id' => $card->id, 'interview_id' => $interview->id]);

        return $card;
    }
}
