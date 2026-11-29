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

/**
 * What the applications of a survey say, question by question (see ApplicationAnswers for what is read and when). Each
 * question goes through the minimum its application froze, counted on the people who answered that question.
 *
 * Under a cut (anonymous roster applications only, one attribute at a time) each question is grouped by the people who answered it, and
 * Results' complementary suppression decides which groups are shown. The answers with no group (a person with no center or area) are a rest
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
            $results[] = $cut === null || $result->hidden || $result->textCount !== null ? $result : self::cut($result, $question, $answers);
        }

        return $results;
    }

    /** @return list<QuestionResult> every question of the last launched version, summed over the applications that may enter it */
    public static function forPool(ApplicationPool $pool): array
    {
        $reference = self::reference($pool->survey);
        if ($reference === null) {
            return [];
        }
        $loaded = ApplicationAnswers::load($pool->survey->mode, $pool->applications);
        $summed = $pool->survey->mode === SurveyMode::Anonymous ? Thresholds::summed() : Thresholds::live();

        $results = [];
        foreach (self::asked($reference) as $question) {
            $values = [];
            $texts = 0;
            $reworded = false;
            foreach ($loaded as $answers) {
                $own = self::comparable($answers, $question);
                if ($own !== null && self::standsAlone($answers, $own)) {
                    array_push($values, ...$answers->values($question->key));
                    $texts += $answers->textCount($question->key);
                    $reworded = $reworded || self::reworded($own, $question);
                }
            }
            $results[] = QuestionTally::of($question, $values, $texts, $summed, $reworded);
        }

        return $results;
    }

    /**
     * One point for each application with results whose question is comparable with the last launched version's, in the
     * order they close; `value` is null where the application hid it.
     *
     * @return list<array{applicationId: string, name: string, closesOn: string, value: QuestionResult|null}>
     */
    public static function trend(Survey $survey, string $questionKey): array
    {
        $question = self::reference($survey)?->question($questionKey);
        if ($question === null || $question->type === QuestionType::Info) {
            return [];
        }

        $points = [];
        $applications = array_values($survey->applications()->orderBy('closes_on')->orderBy('id')->get()->all());
        foreach (ApplicationAnswers::load($survey->mode, $applications) as $answers) {
            $own = self::comparable($answers, $question);
            if ($own !== null) {
                $result = QuestionTally::of($question, $answers->values($questionKey), $answers->textCount($questionKey), $answers->thresholds, self::reworded($own, $question));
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

    private static function cut(QuestionResult $result, Question $question, ApplicationAnswers $answers): QuestionResult
    {
        $byGroup = [];
        foreach ($answers->rows as $row) {
            if (($row['answers'][$question->key] ?? null) !== null) {
                $byGroup[$row['group'] ?? self::REST][] = $row;
            }
        }

        $shown = [];
        foreach ($answers->thresholds->visible(array_map(count(...), $byGroup)) as $group) {
            if ($group !== self::REST) {
                $shown[$group] = QuestionTally::of($question, ApplicationAnswers::valuesIn($byGroup[$group], $question->key), 0, $answers->thresholds);
            }
        }

        return $result->withGroups($shown, count($shown) !== count($byGroup));
    }

    /** The definition of the survey's last launched version: the one sums and trends follow. */
    private static function reference(Survey $survey): ?SurveyDefinition
    {
        $version = $survey->versions()->whereNotNull('frozen_at')->orderByDesc('number')->first();

        return $version === null ? null : SurveyDefinition::fromArray($version->definition, $survey->mode);
    }

    /** The application's own question with the reference's key, when what it counts is the same. */
    private static function comparable(ApplicationAnswers $answers, Question $reference): ?Question
    {
        $own = $answers->definition->question($reference->key);

        return $own !== null && $own->comparableWith($reference) ? $own : null;
    }

    /**
     * Whether the question may enter a sum from its application alone. A number met the minimum per group the application
     * froze: under the index's floor the application already shows the distribution the index comes from. A text, which
     * can tell who wrote it, needs its own floor of texts in its application, or one sum minus another would show texts
     * no application showed.
     */
    private static function standsAlone(ApplicationAnswers $answers, Question $own): bool
    {
        $isText = $own->type === QuestionType::ShortText || $own->type === QuestionType::LongText;

        return $isText ? $answers->thresholds->texts($answers->textCount($own->key)) : $answers->thresholds->met(count($answers->values($own->key)));
    }

    private static function reworded(Question $own, Question $reference): bool
    {
        return $own->title !== $reference->title || $own->scaleLabels !== $reference->scaleLabels;
    }

    /** @return list<Question> */
    private static function asked(SurveyDefinition $definition): array
    {
        return array_values(array_filter($definition->questions(), fn (Question $question): bool => $question->type !== QuestionType::Info));
    }
}
