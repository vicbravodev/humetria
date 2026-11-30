<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Surveys\Enums\CutAttribute;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\Definition\Question;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use App\Support\CellGeneralizer;

/**
 * What the applications of a survey say, question by question (see ApplicationAnswers for what is read and when). Each
 * question goes through the minimum its application froze, counted on the people who answered that question.
 *
 * Under a cut (anonymous roster applications only, one attribute at a time) each question is grouped by the people who answered it, their
 * cells generalized first so that no two cuts differ by fewer than the minimum, and Results' complementary suppression decides which groups
 * are shown. The answers with no group (a person with no center or area) are a rest
 * that takes part in the suppression and is never shown. Texts are never cut.
 *
 * A sum or a trend follows the questions of the survey's last launched version. An application enters a question only
 * when its own question is comparable with that one and, in that application alone, met the minimum per group it froze (its
 * texts, the floor of texts too): so subtracting one sum from another never reveals what an application hid. The floors
 * of texts and of the index also apply to the sum.
 */
final class ResultsBuilder
{
    private const string REST = '__rest';

    /** The fields a cell drops while it is under the minimum, the finest and least useful to act on first. */
    private const array GENERALIZE = [CutAttribute::TenureBand->value, CutAttribute::Area->value, CutAttribute::WorkCenter->value]; // @pest-mutate-ignore: RemoveArrayItem

    /** @return list<QuestionResult> every question of the application's version in order, info blocks left out */
    public static function forApplication(Application $application, ?CutAttribute $cut = null): array
    {
        $mode = $application->survey()->firstOrFail()->mode;
        // Only an anonymous roster application carries each response's group.
        $cut = $mode === SurveyMode::Anonymous && $application->entry === EntryChannel::Roster ? $cut : null;
        $answers = ApplicationAnswers::load($mode, [$application], $cut)[$application->id] ?? null;
        if ($answers === null) {
            return [];
        }

        $results = [];
        foreach (self::asked($answers->definition) as $question) {
            $result = $answers->result($question);
            $results[] = $cut === null || $result->hidden || $result->textCount !== null ? $result : self::cut($result, $question, $answers, $cut);
        }

        return $results;
    }

    /** @return list<QuestionResult> every question of the last launched version, summed over the applications that may enter it */
    public static function forPool(ApplicationPool $pool): array
    {
        $scope = Scope::pool($pool);

        return $scope === null ? [] : array_map($scope->result(...), self::asked($scope->definition));
    }

    /**
     * One point for each application with results whose question is comparable with the last launched version's, in the
     * order they close; `value` is null where the application hid it.
     *
     * @param  list<string>|null  $applicationIds  only these applications (a sum's); null for all of the survey's
     * @return list<array{applicationId: string, name: string, closesOn: string, value: QuestionResult|null}>
     */
    public static function trend(Survey $survey, string $questionKey, ?array $applicationIds = null): array
    {
        $question = self::reference($survey)?->question($questionKey);
        if ($question === null || $question->type === QuestionType::Info) {
            return [];
        }

        $points = [];
        $applications = array_values($survey->applications()->when($applicationIds !== null, fn ($query) => $query->whereKey($applicationIds ?? []))
            ->orderBy('closes_on')->orderBy('created_at')->orderBy('id')->get()->all());
        foreach (ApplicationAnswers::load($survey->mode, $applications) as $answers) {
            $own = Scope::comparable($answers, $question);
            if ($own !== null) {
                $result = QuestionTally::of($question, $answers->values($questionKey), $answers->textCount($questionKey), $answers->thresholds, Scope::reworded($own, $question));
                $points[] = [
                    'applicationId' => $answers->application->id,
                    'name' => $answers->application->name,
                    'closesOn' => $answers->application->closes_on->toDateString(),
                    'value' => $result->hidden ? null : $result,
                ];
            }
        }

        return $points;
    }

    /**
     * Only the people who answered the question are cut, and their cells are generalized first (tenure, then area, then
     * center go while a cell is under the minimum): a cut's group of 8 and another cut's group of 6 can never differ by
     * the 2 people of one small cell, for this question or any other.
     */
    private static function cut(QuestionResult $result, Question $question, ApplicationAnswers $answers, CutAttribute $by): QuestionResult
    {
        $answered = [];
        foreach ($answers->rows as $index => $row) {
            if (($row['answers'][$question->key] ?? null) !== null) {
                $answered["r{$index}"] = $row;
            }
        }

        $byGroup = [];
        $cells = CellGeneralizer::generalize(array_map(fn (array $row): array => $row['cell'], $answered), self::GENERALIZE, $answers->thresholds->met(...));
        foreach ($cells as $id => $cell) {
            $byGroup[$cell[$by->value] ?? self::REST][] = $answered[$id];
        }

        $shown = [];
        foreach ($answers->thresholds->visible(array_map(count(...), $byGroup)) as $group) {
            if ($group !== self::REST) {
                $shown[$group] = QuestionTally::of($question, ApplicationAnswers::valuesIn($byGroup[$group], $question->key), 0, $answers->thresholds);
            }
        }

        // Which groups are left out is never told from here: that depends on who answered. A page names them from who was invited.
        return $result->withGroups($shown, count($shown) !== count($byGroup));
    }

    /** The definition of the survey's last launched version: the one sums and trends follow. */
    private static function reference(Survey $survey): ?SurveyDefinition
    {
        $version = $survey->versions()->whereNotNull('frozen_at')->orderByDesc('number')->first();

        return $version === null ? null : SurveyDefinition::fromArray($version->definition, $survey->mode);
    }

    /** @return list<Question> */
    private static function asked(SurveyDefinition $definition): array
    {
        return array_values(array_filter($definition->questions(), fn (Question $question): bool => $question->type !== QuestionType::Info));
    }
}
