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
        $base = count($values);
        if (! $thresholds->met($base)) {
            return new QuestionResult($question->key, $question->type, $question->title, $wordingChanged, true, null);
        }

        return new QuestionResult(
            $question->key,
            $question->type,
            $question->title,
            $wordingChanged,
            false,
            $base,
            options: self::options(self::labels($question), $values, $base),
        );
    }

    /** @return array<string, string> the label of each stored value, in the order they are shown */
    private static function labels(Question $question): array
    {
        if ($question->type === QuestionType::YesNo) {
            return ['yes' => 'Sí', 'no' => 'No'];
        }
        $labels = array_combine($question->options, $question->options);

        return $question->allowOther ? $labels + [AnswerSheet::OTHER => 'Otra'] : $labels;
    }

    /**
     * @param  array<string, string>  $labels
     * @param  list<mixed>  $values
     * @return list<array{label: string, count: int, pct: int}>
     */
    private static function options(array $labels, array $values, int $base): array
    {
        $counts = array_fill_keys(array_keys($labels), 0);
        foreach ($values as $value) {
            foreach (is_array($value) ? $value : [$value] as $marked) {
                if (is_string($marked) && isset($counts[$marked])) {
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
