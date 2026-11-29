<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Support\AnswerSheet;
use App\Modules\Surveys\Support\Definition\Question;

/**
 * Counts the answers to one question. The minimum is applied to the people who answered it, never to the rows: a section
 * few people saw, or an optional question few answered, is hidden even when many answered the survey.
 */
final class QuestionTally
{
    /**
     * @param  list<mixed>  $values  the stored answers of the people who answered it, one each
     * @param  int  $textCount  open texts: how many there are
     */
    public static function of(Question $question, array $values, int $textCount, Thresholds $thresholds, bool $wordingChanged = false): QuestionResult
    {
        $isText = $question->type === QuestionType::ShortText || $question->type === QuestionType::LongText;
        $base = $isText ? $textCount : count($values);
        if ($isText ? ! $thresholds->texts($base) : ! $thresholds->met($base)) {
            return new QuestionResult($question->key, $question->type, $question->title, $wordingChanged, true, null);
        }

        $shown = new QuestionResult($question->key, $question->type, $question->title, $wordingChanged, false, $base);

        return match ($question->type) {
            QuestionType::Scale => self::scale($shown, $values),
            QuestionType::Matrix => self::matrix($shown, $question, $values),
            QuestionType::Recommend => self::recommend($shown, $values, $thresholds),
            QuestionType::ShortText, QuestionType::LongText => self::with($shown, textCount: $base),
            QuestionType::Number, QuestionType::Date, QuestionType::Info => $shown,
            default => self::with($shown, options: self::options(self::labels($question), $values, $base)),
        };
    }

    /** @param  list<mixed>  $values */
    private static function scale(QuestionResult $shown, array $values): QuestionResult
    {
        $base = count($values);
        $options = self::options(self::points(1, 5), $values, $base);

        return self::with($shown, options: $options, favorable: self::percent($options[3]['count'] + $options[4]['count'], $base));
    }

    /** @param  list<mixed>  $values */
    private static function matrix(QuestionResult $shown, Question $question, array $values): QuestionResult
    {
        $base = count($values);
        $rows = [];
        $favorable = 0;
        foreach ($question->rows as $index => $row) {
            $column = array_map(fn (mixed $value): mixed => is_array($value) ? ($value[$index] ?? null) : null, $values);
            $counts = array_column(self::options(self::points(1, 5), $column, $base), 'count');
            $favorable += $counts[3] + $counts[4];
            $rows[] = [
                'row' => $row,
                'distribution' => array_map(fn (int $count): int => self::percent($count, $base), $counts),
                'favorable' => self::percent($counts[3] + $counts[4], $base),
            ];
        }

        return self::with($shown, favorable: self::percent($favorable, $base * count($question->rows)), matrix: $rows);
    }

    /** @param  list<mixed>  $values */
    private static function recommend(QuestionResult $shown, array $values, Thresholds $thresholds): QuestionResult
    {
        $base = count($values);
        $options = self::options(self::points(0, 10), $values, $base);
        if (! $thresholds->recommend($base)) {
            return self::with($shown, options: $options);
        }

        $counts = array_column($options, 'count');
        $detractors = array_sum(array_slice($counts, 0, 7));
        $passives = $counts[7] + $counts[8];
        $promoters = $counts[9] + $counts[10];

        return self::with($shown, options: $options, recommend: [
            'score' => (int) round(100 * ($promoters - $detractors) / $base),
            'promoters' => self::percent($promoters, $base),
            'passives' => self::percent($passives, $base),
            'detractors' => self::percent($detractors, $base),
        ]);
    }

    /**
     * The result with these figures.
     *
     * @param  list<array{label: string, count: int, pct: int}>|null  $options
     * @param  list<array{row: string, distribution: list<int>, favorable: int}>|null  $matrix
     * @param  array{score: int, promoters: int, passives: int, detractors: int}|null  $recommend
     */
    private static function with(QuestionResult $shown, ?array $options = null, ?int $favorable = null, ?array $matrix = null, ?array $recommend = null, ?int $textCount = null): QuestionResult
    {
        return new QuestionResult($shown->key, $shown->type, $shown->title, $shown->wordingChanged, false, $shown->base, $options, $favorable, $matrix, $recommend, $textCount);
    }

    /** @return array<int, string> the points of a scale, each its own label */
    private static function points(int $from, int $to): array
    {
        $points = range($from, $to);

        return array_combine($points, array_map(strval(...), $points));
    }

    /** @return array<array-key, string> the label of each stored value (PHP turns a numeric one into an int key), in the order they are shown */
    private static function labels(Question $question): array
    {
        if ($question->type === QuestionType::YesNo) {
            return ['yes' => 'Sí', 'no' => 'No'];
        }
        $labels = array_combine($question->options, $question->options);

        return $question->allowOther ? $labels + [AnswerSheet::OTHER => 'Otra'] : $labels;
    }

    /**
     * @param  array<array-key, string>  $labels
     * @param  list<mixed>  $values
     * @return list<array{label: string, count: int, pct: int}>
     */
    private static function options(array $labels, array $values, int $base): array
    {
        $counts = array_fill_keys(array_keys($labels), 0);
        foreach ($values as $value) {
            foreach (is_array($value) ? $value : [$value] as $marked) {
                if ((is_string($marked) || is_int($marked)) && isset($counts[$marked])) {
                    $counts[$marked]++;
                }
            }
        }

        $options = [];
        foreach ($labels as $value => $label) {
            $options[] = ['label' => $label, 'count' => $counts[$value], 'pct' => self::percent($counts[$value], $base)];
        }

        return $options;
    }

    /** A whole percentage, half up. */
    private static function percent(int $part, int $whole): int
    {
        return intdiv(200 * $part + $whole, 2 * $whole);
    }
}
