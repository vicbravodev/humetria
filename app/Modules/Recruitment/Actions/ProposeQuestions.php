<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Agents\QuestionProposer;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\RecruitmentAi;
use App\Modules\Recruitment\Support\VacancyText;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Proponer preguntas con IA»: kit questions for the saved criteria, each with the anchors of its four levels, for HR to
 * accept or edit in the kit. Nothing is saved. A question of a criterion the vacancy does not have is dropped; anchors that
 * are not four, or one too long, give way to the ones a new question starts with.
 */
final readonly class ProposeQuestions
{
    public function __construct(private RecruitmentAi $ai, private VacancyText $text) {}

    /**
     * @return list<array{id: null, criterionId: string, text: string, anchors: list<string>}>
     *
     * @throws ValidationException on `ai`
     */
    public function handle(Vacancy $vacancy): array
    {
        $this->ai->ensureOn($vacancy);
        $criteria = $this->text->criteria($vacancy)->values();

        if ($criteria->isEmpty()) {
            throw RecruitmentAi::refusal('Guarda primero los criterios del perfil: cada pregunta evalúa uno.');
        }

        $answer = $this->ai->ask(QuestionProposer::make(), 'recruitment_question_proposer', $this->ai->redact($this->text->numbered($criteria)))['answer'];
        $proposed = [];

        foreach (RecruitmentAi::rows($answer['questions'] ?? null) as $row) {
            $number = $row['criterion'] ?? null;
            $criterion = is_int($number) ? $criteria->get($number - 1) : null;
            $text = mb_substr(RecruitmentAi::text($row['text'] ?? null), 0, 500);

            if ($criterion !== null && $text !== '') {
                $proposed[] = ['id' => null, 'criterionId' => $criterion->id, 'text' => $text, 'anchors' => self::anchors($row['anchors'] ?? null)];
            }
        }

        Log::info('recruitment.kit_questions_proposed', ['vacancy_id' => $vacancy->id, 'questions' => count($proposed)]);

        return $proposed;
    }

    /** @return list<string> */
    private static function anchors(mixed $given): array
    {
        $anchors = is_array($given) ? array_map(RecruitmentAi::text(...), array_values($given)) : [];

        return count($anchors) === 4 && array_filter($anchors, fn (string $anchor): bool => $anchor === '' || mb_strlen($anchor) > 120) === []
            ? $anchors
            : SaveInterviewKit::DEFAULT_ANCHORS;
    }
}
