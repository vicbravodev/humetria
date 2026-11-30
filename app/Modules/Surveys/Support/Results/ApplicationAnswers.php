<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\CutAttribute;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\Definition\Question;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use LogicException;

/**
 * The answers of one application that has results, read once from the table of its survey's mode, with its version's
 * definition and the minimums it froze. An anonymous application has results only once closed, and nothing of it is read
 * before; an identified one, live from its launch. The anonymous texts are only counted, from their own table.
 */
final readonly class ApplicationAnswers
{
    /**
     * @param  list<array{answers: array<string, mixed>, cell: array<string, string|null>}>  $rows
     * @param  array<string, int>|null  $texts  anonymous: the texts of each question; identified: they are in the answers
     */
    private function __construct(
        public Application $application,
        public SurveyDefinition $definition,
        public Thresholds $thresholds,
        public array $rows,
        private ?array $texts,
    ) {}

    /**
     * The applications of a survey that have results, by id, in the order given, each read with one query per table.
     *
     * @param  list<Application>  $applications
     * @return array<string, self>
     */
    public static function load(SurveyMode $mode, array $applications, ?CutAttribute $cut = null): array
    {
        // Ceiling: every response of the applications is held in memory; with many applications of thousands of responses each, count per question in SQL instead.
        $available = array_values(array_filter($applications, fn (Application $application): bool => self::hasResults($application, $mode)));
        if ($available === []) {
            return [];
        }

        $ids = array_map(fn (Application $application): string => $application->id, $available);
        $definitions = [];
        foreach (SurveyVersion::query()->whereKey(array_map(fn (Application $application): string => $application->version_id, $available))->get(['id', 'definition']) as $version) {
            $definitions[$version->id] = $version->definition;
        }
        $rows = $mode === SurveyMode::Anonymous ? self::anonymousRows($ids, $cut) : self::identifiedRows($ids);
        $texts = $mode === SurveyMode::Anonymous ? self::commentCounts($ids) : null;

        $loaded = [];
        foreach ($available as $application) {
            $loaded[$application->id] = new self(
                $application,
                SurveyDefinition::fromArray($definitions[$application->version_id] ?? throw new LogicException("The version of the application {$application->id} is missing."), $mode),
                $mode === SurveyMode::Anonymous ? Thresholds::at(self::frozenMinimum($application)) : Thresholds::live(),
                $rows[$application->id] ?? [],
                $texts === null ? null : $texts[$application->id] ?? [],
            );
        }

        return $loaded;
    }

    /** @return list<mixed> the answers to the question, of those who answered it */
    public function values(string $key): array
    {
        return self::valuesIn($this->rows, $key);
    }

    /**
     * @param  list<array{answers: array<string, mixed>, cell: array<string, string|null>}>  $rows
     * @return list<mixed>
     */
    public static function valuesIn(array $rows, string $key): array
    {
        $values = [];
        foreach ($rows as $row) {
            if (($row['answers'][$key] ?? null) !== null) {
                $values[] = $row['answers'][$key];
            }
        }

        return $values;
    }

    /** How many open texts the question has. */
    public function textCount(string $key): int
    {
        return $this->texts === null ? count($this->values($key)) : $this->texts[$key] ?? 0;
    }

    /** What the question says in this application alone, with its own minimums. */
    public function result(Question $question, bool $wordingChanged = false): QuestionResult
    {
        return QuestionTally::of($question, $this->values($question->key), $this->textCount($question->key), $this->thresholds, $wordingChanged);
    }

    /** Whether the application has results: an anonymous one once closed, an identified one from its launch. */
    public static function hasResults(Application $application, SurveyMode $mode): bool
    {
        return $mode === SurveyMode::Anonymous
            ? $application->status === ApplicationStatus::Closed
            : $application->status !== ApplicationStatus::Draft;
    }

    private static function frozenMinimum(Application $application): int
    {
        return $application->min_group ?? throw new LogicException("The application {$application->id} launched without its minimum per group.");
    }

    /**
     * Under a cut, each response carries its whole cell (work center, area and tenure band, by CutAttribute value): a cut
     * generalizes the cells before grouping by one of them, so no two cuts can be subtracted (ResultsBuilder).
     *
     * @param  list<string>  $ids
     * @return array<string, list<array{answers: array<string, mixed>, cell: array<string, string|null>}>>
     */
    private static function anonymousRows(array $ids, ?CutAttribute $cut): array
    {
        $attributes = $cut === null ? [] : CutAttribute::cases();
        $columns = ['application_id', 'answers', ...array_map(fn (CutAttribute $attribute): string => $attribute->column(), $attributes)];
        $rows = [];
        foreach (AnonymousResponse::query()->whereIn('application_id', $ids)->get($columns) as $response) {
            $cell = [];
            foreach ($attributes as $attribute) {
                $value = $response->getAttribute($attribute->column());
                $cell[$attribute->value] = is_string($value) ? $value : null;
            }
            $rows[$response->application_id][] = ['answers' => $response->answers, 'cell' => $cell];
        }

        return $rows;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, list<array{answers: array<string, mixed>, cell: array{}}>>
     */
    private static function identifiedRows(array $ids): array
    {
        $rows = [];
        foreach (IdentifiedResponse::query()->whereIn('application_id', $ids)->get(['application_id', 'answers']) as $response) {
            $rows[$response->application_id][] = ['answers' => $response->answers, 'cell' => []];
        }

        return $rows;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, int>> how many texts each question has, by application
     */
    private static function commentCounts(array $ids): array
    {
        $counts = [];
        $rows = AnonymousComment::query()->whereIn('application_id', $ids)->groupBy('application_id', 'question_key')
            ->selectRaw('application_id, question_key, count(*) as texts')->toBase()->get();
        foreach ($rows as $row) {
            if (is_string($row->application_id) && is_string($row->question_key) && is_int($row->texts)) {
                $counts[$row->application_id][$row->question_key] = $row->texts;
            }
        }

        return $counts;
    }
}
