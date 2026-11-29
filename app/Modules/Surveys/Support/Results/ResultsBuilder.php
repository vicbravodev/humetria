<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Surveys\Enums\ApplicationStatus;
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
 */
final class ResultsBuilder
{
    /** @return list<QuestionResult> every question of the application's version in order, info blocks left out */
    public static function forApplication(Application $application): array
    {
        $mode = $application->survey()->firstOrFail()->mode;
        if (! self::available($application, $mode)) {
            return [];
        }

        $thresholds = $mode === SurveyMode::Anonymous ? Thresholds::at(self::frozenMinimum($application)) : Thresholds::live();
        $rows = self::answers($mode, $application);
        $texts = $mode === SurveyMode::Anonymous ? self::commentCounts($application) : [];

        $results = [];
        foreach (self::asked(SurveyDefinition::fromArray($application->version()->firstOrFail()->definition, $mode)) as $question) {
            $values = self::values($rows, $question->key);
            $results[] = QuestionTally::of($question, $values, $texts[$question->key] ?? count($values), $thresholds);
        }

        return $results;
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

    /** @return list<array<string, mixed>> the answers of each response, from the table of the survey's mode */
    private static function answers(SurveyMode $mode, Application $application): array
    {
        $query = $mode === SurveyMode::Anonymous ? AnonymousResponse::query() : IdentifiedResponse::query();

        return array_values($query->where('application_id', $application->id)->get(['answers'])->map(fn (AnonymousResponse|IdentifiedResponse $response): array => $response->answers)->all());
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
     * @param  list<array<string, mixed>>  $rows
     * @return list<mixed> the answers to the question, of those who answered it
     */
    private static function values(array $rows, string $key): array
    {
        $values = [];
        foreach ($rows as $answers) {
            if (($answers[$key] ?? null) !== null) {
                $values[] = $answers[$key];
            }
        }

        return $values;
    }
}
