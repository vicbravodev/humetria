<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\QuestionType;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyQuestion;
use Illuminate\Support\Facades\Log;

/**
 * The questions a vacancy asks whoever applies, in their order. A question that stays keeps its id (the answers point at it);
 * one that is no longer sent goes. A knockout one carries the answers it accepts.
 */
final readonly class SaveVacancyQuestions
{
    /**
     * @param  list<array{id: string|null, text: string, type: QuestionType, options: list<string>|null, knockout: bool, knockoutAnswer: list<string>|null}>  $questions
     */
    public function handle(Vacancy $vacancy, array $questions): void
    {
        $existing = VacancyQuestion::query()->where('vacancy_id', $vacancy->id)->get()->keyBy('id');
        $kept = [];

        foreach ($questions as $position => $question) {
            $row = [
                'text' => $question['text'], 'type' => $question['type'], 'options' => $question['options'],
                'knockout' => $question['knockout'], 'knockout_answer' => $question['knockout'] ? $question['knockoutAnswer'] : null, 'position' => $position,
            ];
            $current = $question['id'] === null ? null : $existing->get($question['id']);

            if ($current === null) {
                VacancyQuestion::query()->create([...$row, 'tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id]);
            } else {
                $current->update($row);
                $kept[] = $current->id;
            }
        }

        VacancyQuestion::query()->whereKey($existing->keys()->diff($kept)->all())->delete();

        Log::info('recruitment.questions_saved', ['vacancy_id' => $vacancy->id, 'count' => count($questions)]);
    }
}
