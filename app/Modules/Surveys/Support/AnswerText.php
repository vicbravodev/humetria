<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Support\Definition\Question;
use Carbon\CarbonImmutable;

/**
 * What one person answered to one question of an identified survey, written out for the view by person: «4 de 5», «Sí»,
 * «Otra: lo que escribió». Null when the question went unanswered or the value has another shape.
 */
final class AnswerText
{
    /** @param  array<string, mixed>  $answers  the person's answers, «Otra» written under `<key>.other` */
    public static function of(Question $question, array $answers): ?string
    {
        $value = $answers[$question->key] ?? null;
        $other = $answers["{$question->key}.other"] ?? null;

        return match ($question->type) {
            QuestionType::Scale => is_int($value) ? "{$value} de 5" : null,
            QuestionType::Recommend => is_int($value) ? "{$value} de 10" : null,
            QuestionType::YesNo => match ($value) {
                'yes' => 'Sí',
                'no' => 'No',
                default => null,
            },
            QuestionType::SingleChoice => is_string($value) ? self::choice($value, $other) : null,
            QuestionType::MultipleChoice => is_array($value) && $value !== [] ? implode(', ', array_map(fn (mixed $marked): string => self::choice(is_string($marked) ? $marked : '', $other), $value)) : null,
            QuestionType::Matrix => is_array($value) ? self::matrix($question, $value) : null,
            QuestionType::Number => is_int($value) || is_float($value) ? (string) $value : null,
            QuestionType::Date => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? CarbonImmutable::parse($value)->settings(['locale' => 'es'])->isoFormat('D [de] MMMM [de] YYYY') : null,
            QuestionType::ShortText, QuestionType::LongText => is_string($value) && $value !== '' ? $value : null,
            QuestionType::Info => null,
        };
    }

    private static function choice(string $value, mixed $other): string
    {
        if ($value !== AnswerSheet::OTHER) {
            return $value;
        }

        return is_string($other) && $other !== '' ? "Otra: {$other}" : 'Otra';
    }

    /** @param  array<array-key, mixed>  $value */
    private static function matrix(Question $question, array $value): ?string
    {
        $rows = [];
        foreach ($question->rows as $index => $row) {
            if (is_int($value[$index] ?? null)) {
                $rows[] = "{$row}: {$value[$index]}";
            }
        }

        return $rows === [] ? null : implode(' · ', $rows);
    }
}
