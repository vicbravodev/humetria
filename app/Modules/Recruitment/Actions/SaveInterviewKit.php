<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Scorecard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The kit of an interview stage of a vacancy: its questions in a fixed order, each tied to a criterion of the profile and
 * scored 1 to 4 with an anchor per level. A new question without anchors starts with the ones of the approved design. A
 * question that stays keeps its id (the scorecards are keyed by it); one that is no longer sent goes. Once a scorecard
 * of an interview of that stage was sent, the kit is fixed: everyone of the stage scores the same questions.
 */
final readonly class SaveInterviewKit
{
    /** What each level of the scale means, until RH writes its own for the question. */
    public const array DEFAULT_ANCHORS = ['No lo demuestra', 'Lo hace con ayuda', 'Lo hace solo', 'Lo enseña a otros']; // @pest-mutate-ignore: RemoveArrayItem

    public const string LOCKED = 'Este kit ya tiene evaluaciones enviadas y no se puede cambiar: quienes entrevistan en esta etapa deben calificar las mismas preguntas con las mismas anclas.';

    /** Whether a scorecard of an interview of the stage was sent, which fixes its kit. */
    public static function locked(string $stageId): bool
    {
        return Scorecard::query()->whereNotNull('submitted_at')->whereIn('interview_id', Interview::query()->select('id')->where('pipeline_stage_id', $stageId))->exists();
    }

    /**
     * @param  list<array{id: string|null, criterionId: string, text: string, anchors: list<string>|null}>  $questions  the request checked each criterion is of the stage's vacancy
     *
     * @throws ValidationException on `questions` once the kit is fixed.
     */
    public function handle(PipelineStage $stage, array $questions): InterviewKit
    {
        if (self::locked($stage->id)) {
            throw ValidationException::withMessages(['questions' => self::LOCKED]);
        }

        return DB::transaction(function () use ($stage, $questions): InterviewKit {
            $kit = InterviewKit::query()->firstOrCreate(['pipeline_stage_id' => $stage->id], ['tenant_id' => $stage->tenant_id]);
            $existing = KitQuestion::query()->where('interview_kit_id', $kit->id)->get()->keyBy('id');
            $kept = [];

            foreach ($questions as $position => $question) {
                $current = $question['id'] === null ? null : $existing->get($question['id']);
                $row = ['job_criterion_id' => $question['criterionId'], 'text' => $question['text'], 'position' => $position];

                if ($current === null) {
                    KitQuestion::query()->create([...$row, 'tenant_id' => $kit->tenant_id, 'interview_kit_id' => $kit->id, 'anchors' => $question['anchors'] ?? self::DEFAULT_ANCHORS]);
                } else {
                    $current->update([...$row, 'anchors' => $question['anchors'] ?? $current->anchors]);
                    $kept[] = $current->id;
                }
            }

            KitQuestion::query()->whereKey($existing->keys()->diff($kept)->all())->delete();

            Log::info('recruitment.interview_kit_saved', ['pipeline_stage_id' => $stage->id, 'questions' => count($questions)]);

            return $kit;
        });
    }
}
