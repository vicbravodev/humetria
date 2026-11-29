<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\CutAttribute;
use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Support\Definition\Question;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use LogicException;

/**
 * What the applications of a survey say, question by question. An anonymous application has results only once it is
 * closed (nothing is read before: watching a group grow from four to five would point at the fifth), each question goes
 * through the minimum the application froze, counted on the people who answered that question, and its texts are only
 * counted, from the comments table. An identified one is read live from its own table, with no minimums; an anonymous one
 * never reads that table.
 *
 * Under a cut (anonymous only, one attribute at a time) each question is grouped by the people who answered it, and
 * Results' complementary suppression decides which groups are shown. The answers with no group (an open link) are a rest
 * that takes part in the suppression and is never shown. Texts are never cut.
 */
final class ResultsBuilder
{
    private const string REST = '__rest';

    /** @return list<QuestionResult> every question of the application's version in order, info blocks left out */
    public static function forApplication(Application $application, ?CutAttribute $cut = null): array
    {
        $mode = $application->survey()->firstOrFail()->mode;
        if (! self::available($application, $mode)) {
            return [];
        }

        $thresholds = $mode === SurveyMode::Anonymous ? Thresholds::at(self::frozenMinimum($application)) : Thresholds::live();
        $cut = $mode === SurveyMode::Anonymous ? $cut : null;
        $rows = self::answers($mode, $application, $cut);
        $texts = $mode === SurveyMode::Anonymous ? self::commentCounts($application) : [];

        $results = [];
        foreach (self::asked(SurveyDefinition::fromArray($application->version()->firstOrFail()->definition, $mode)) as $question) {
            $values = self::values($rows, $question->key);
            $result = QuestionTally::of($question, $values, $texts[$question->key] ?? count($values), $thresholds);
            $results[] = $cut === null || $result->hidden || $result->textCount !== null ? $result : self::cut($result, $question, $rows, $thresholds);
        }

        return $results;
    }

    /** @param  list<array{answers: array<string, mixed>, group: string|null}>  $rows */
    private static function cut(QuestionResult $result, Question $question, array $rows, Thresholds $thresholds): QuestionResult
    {
        $byGroup = [];
        foreach ($rows as $row) {
            if (($row['answers'][$question->key] ?? null) !== null) {
                $byGroup[$row['group'] ?? self::REST][] = $row;
            }
        }

        $shown = [];
        foreach ($thresholds->visible(array_map(count(...), $byGroup)) as $group) {
            if ($group !== self::REST) {
                $shown[$group] = QuestionTally::of($question, self::values($byGroup[$group], $question->key), 0, $thresholds);
            }
        }

        return $result->withGroups($shown, count($shown) !== count($byGroup));
    }

    /** An anonymous application only once it closed; an identified one live, from its launch. */
    private static function available(Application $application, SurveyMode $mode): bool
    {
        return $mode === SurveyMode::Anonymous
            ? $application->status === ApplicationStatus::Closed
            : $application->status !== ApplicationStatus::Draft;
    }

    private static function frozenMinimum(Application $application): int
    {
        return $application->min_group ?? throw new LogicException("The application {$application->id} launched without its minimum per group.");
    }

    /** @return list<Question> */
    private static function asked(SurveyDefinition $definition): array
    {
        return array_values(array_filter($definition->questions(), fn (Question $question): bool => $question->type !== QuestionType::Info));
    }

    /** @return list<array{answers: array<string, mixed>, group: string|null}> each response, from the table of the survey's mode, with its group under the cut */
    private static function answers(SurveyMode $mode, Application $application, ?CutAttribute $cut): array
    {
        if ($mode === SurveyMode::Identified) {
            return array_values(IdentifiedResponse::query()->where('application_id', $application->id)->get(['answers'])
                ->map(fn (IdentifiedResponse $response): array => ['answers' => $response->answers, 'group' => null])->all());
        }

        $columns = $cut === null ? ['answers'] : ['answers', $cut->column()];

        return array_values(AnonymousResponse::query()->where('application_id', $application->id)->get($columns)
            ->map(fn (AnonymousResponse $response): array => ['answers' => $response->answers, 'group' => $cut === null ? null : self::group($response->getAttribute($cut->column()))])->all());
    }

    private static function group(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /** @return array<string, int> how many texts each question has */
    private static function commentCounts(Application $application): array
    {
        $counts = [];
        $rows = AnonymousComment::query()->where('application_id', $application->id)->groupBy('question_key')->selectRaw('question_key, count(*) as texts')->toBase()->get();
        foreach ($rows as $row) {
            if (is_string($row->question_key) && is_int($row->texts)) {
                $counts[$row->question_key] = $row->texts;
            }
        }

        return $counts;
    }

    /**
     * @param  list<array{answers: array<string, mixed>, group: string|null}>  $rows
     * @return list<mixed> the answers to the question, of those who answered it
     */
    private static function values(array $rows, string $key): array
    {
        $values = [];
        foreach ($rows as $row) {
            if (($row['answers'][$key] ?? null) !== null) {
                $values[] = $row['answers'][$key];
            }
        }

        return $values;
    }
}
