<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Surveys\Enums\CutAttribute;
use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Support\Definition\Question;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;

/**
 * What results are read over: one application with results, or the applications of a pool, with the definition their
 * questions follow (the application's own; the survey's last launched version for a pool).
 *
 * In a pool an application enters a question only when its own question is comparable with the reference's and, in that
 * application alone, met the minimum per group it froze (its texts, the floor of texts too): so subtracting one sum from
 * another never reveals what an application hid. The rows of several questions together come only from the applications
 * that every one of them entered.
 */
final readonly class Scope
{
    /** @param  list<ApplicationAnswers>  $loaded  in the order the applications close */
    private function __construct(
        public SurveyDefinition $definition,
        public SurveyMode $mode,
        public Thresholds $thresholds,
        public Thresholds $groups,
        public array $loaded,
        public bool $pooled,
    ) {}

    /** One application, null while it has no results (an anonymous one until it closes). */
    public static function application(Application $application, ?CutAttribute $cut = null): ?self
    {
        $mode = $application->survey()->firstOrFail()->mode;
        $answers = ApplicationAnswers::load($mode, [$application], $cut)[$application->id] ?? null;

        return $answers === null ? null : new self($answers->definition, $mode, $answers->thresholds, $answers->thresholds, [$answers], false);
    }

    /** The applications of a pool that have results, null when its survey has no launched version. */
    public static function pool(ApplicationPool $pool): ?self
    {
        $version = $pool->survey->versions()->whereNotNull('frozen_at')->orderByDesc('number')->first();
        if ($version === null) {
            return null;
        }
        $mode = $pool->survey->mode;
        $loaded = array_values(ApplicationAnswers::load($mode, $pool->applications));
        $minimums = array_map(fn (ApplicationAnswers $answers): int => $answers->application->min_group ?? 1, $loaded);
        $anonymous = $mode === SurveyMode::Anonymous;

        return new self(
            SurveyDefinition::fromArray($version->definition, $mode),
            $mode,
            $anonymous ? Thresholds::summed() : Thresholds::live(),
            // A group of the sum is held to the strictest minimum among its applications.
            $anonymous ? Thresholds::at(max([1, ...$minimums])) : Thresholds::live(),
            $loaded,
            true,
        );
    }

    /** What the question says over the scope; in a pool, summed over the applications that may enter it. */
    public function result(Question $question): QuestionResult
    {
        if (! $this->pooled) {
            return $this->loaded[0]->result($question);
        }

        $values = [];
        $texts = 0;
        $reworded = false;
        foreach ($this->entering($question) as [$answers, $own]) {
            array_push($values, ...$answers->values($question->key));
            $texts += $answers->textCount($question->key);
            $reworded = $reworded || self::reworded($own, $question);
        }

        return QuestionTally::of($question, $values, $texts, $this->thresholds, $reworded);
    }

    /**
     * What may be rated favorable, apart from the main question: each scale and each row of a matrix whose question is
     * shown, with its favorable share, in the order of the survey.
     *
     * @return list<array{question: Question, row: int|null, favorable: int}>
     */
    public function items(): array
    {
        $main = $this->definition->mainQuestion();
        $items = [];
        foreach ($this->definition->questions() as $question) {
            if ($question->key === $main?->key || ($question->type !== QuestionType::Scale && $question->type !== QuestionType::Matrix)) {
                continue;
            }
            $result = $this->result($question);
            if ($question->type === QuestionType::Scale && $result->favorable !== null) {
                $items[] = ['question' => $question, 'row' => null, 'favorable' => $result->favorable];
            }
            foreach ($result->matrix ?? [] as $row => $tally) {
                $items[] = ['question' => $question, 'row' => $row, 'favorable' => $tally['favorable']];
            }
        }

        return $items;
    }

    /** The survey's average favorable: the mean, as a whole percentage, of every item shown; null without one. */
    public function averageFavorable(): ?int
    {
        $items = $this->items();

        return $items === [] ? null : (int) round(array_sum(array_column($items, 'favorable')) / count($items));
    }

    /**
     * What one response answered to a scale, a matrix row or the main question, as a number: a matrix as a whole is the
     * mean of its rows. Null when it did not answer it.
     *
     * @param  array<string, mixed>  $answers
     */
    public static function valueIn(array $answers, Question $question, ?int $row = null): int|float|null
    {
        $value = $answers[$question->key] ?? null;
        if (! is_array($value)) {
            return is_int($value) ? $value : null;
        }
        if ($row !== null) {
            return is_int($value[$row] ?? null) ? $value[$row] : null;
        }
        $points = array_values(array_filter($value, is_int(...)));

        return $points === [] ? null : array_sum($points) / count($points);
    }

    /** How many of the applications with results enter the question: all of them, or in a pool the ones that may. */
    public function entered(Question $question): int
    {
        return $this->pooled ? count($this->entering($question)) : count($this->loaded);
    }

    /**
     * The answers of each response, of the applications every one of these questions entered.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(Question ...$questions): array
    {
        return array_merge(...array_column($this->rowsByApplication(...$questions), 'rows'));
    }

    /**
     * The same rows by application, each with the minimums it froze: what crosses several questions (a weight, the
     * favorable share of a segment) may take an application only when that crossing holds in it alone, or one sum minus
     * another would show what no application showed.
     *
     * @return list<array{thresholds: Thresholds, rows: list<array<string, mixed>>}>
     */
    public function rowsByApplication(Question ...$questions): array
    {
        $byApplication = [];
        foreach ($this->loaded as $answers) {
            if (! $this->pooled || array_all($questions, fn (Question $question): bool => $this->enters($answers, $question))) {
                $byApplication[] = ['thresholds' => $answers->thresholds, 'rows' => array_column($answers->rows, 'answers')];
            }
        }

        return $byApplication;
    }

    /**
     * The applications that enter the question, each with its own question.
     *
     * @return list<array{ApplicationAnswers, Question}>
     */
    private function entering(Question $question): array
    {
        $entering = [];
        foreach ($this->loaded as $answers) {
            $own = self::comparable($answers, $question);
            if ($own !== null && self::standsAlone($answers, $own)) {
                $entering[] = [$answers, $own];
            }
        }

        return $entering;
    }

    private function enters(ApplicationAnswers $answers, Question $question): bool
    {
        $own = self::comparable($answers, $question);

        return $own !== null && self::standsAlone($answers, $own);
    }

    /** The application's own question with the reference's key, when what it counts is the same. */
    public static function comparable(ApplicationAnswers $answers, Question $reference): ?Question
    {
        $own = $answers->definition->question($reference->key);

        return $own !== null && $own->comparableWith($reference) ? $own : null;
    }

    public static function reworded(Question $own, Question $reference): bool
    {
        return $own->title !== $reference->title || $own->scaleLabels !== $reference->scaleLabels;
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
}
