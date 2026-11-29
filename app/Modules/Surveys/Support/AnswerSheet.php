<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Support\Definition\Question;
use App\Modules\Surveys\Support\Definition\Raw;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use Illuminate\Validation\ValidationException;

/**
 * Checks what a person sent against the version they answered. Only the questions of the sections their answers show
 * are read: whatever came for a hidden section, an info block or a key the version does not have is dropped, never
 * stored. The messages speak to the person as «usted», like the survey.
 */
final class AnswerSheet
{
    /** The value of an «Otra» answer; what the person wrote goes to the texts. */
    public const string OTHER = Raw::RESERVED_TEXT;

    private const string REQUIRED = 'Esta pregunta es obligatoria.';

    private const string CHOOSE = 'Elija una de las opciones.';

    private const string NO_OTHER = 'Esta pregunta no acepta «Otra».';

    private const string OTHER_TEXT = 'Escriba su respuesta en «Otra».';

    private const int SHORT_TEXT = 200; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const int LONG_TEXT = 2000; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * @param  array<array-key, mixed>  $answers  by question key
     *
     * @throws ValidationException with one message per `answers.<question_key>`
     */
    public static function check(SurveyDefinition $definition, array $answers): CheckedAnswers
    {
        $values = [];
        $texts = [];
        $errors = [];
        $visible = $definition->visibleSections($answers);
        foreach ($definition->sections() as $section) {
            if (! in_array($section->key, $visible, true)) {
                continue;
            }
            foreach ($section->questions as $question) {
                $answer = self::blankToNull($answers[$question->key] ?? null);
                if ($question->type === QuestionType::Info || ($answer === null && ! $question->required)) {
                    continue;
                }

                $checked = $answer === null ? self::REQUIRED : self::answer($question, $answer);
                if (is_string($checked)) {
                    $errors["answers.{$question->key}"] = $checked;

                    continue;
                }
                [$value, $text] = $checked;
                if ($value !== null) {
                    $values[$question->key] = $value;
                }
                if ($text !== null) {
                    $texts[$question->key] = $text;
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return new CheckedAnswers($values, $texts);
    }

    /** An empty text or list is no answer. */
    private static function blankToNull(mixed $answer): mixed
    {
        return $answer === [] || (is_string($answer) && trim($answer) === '') ? null : $answer;
    }

    /**
     * The answer as [value, text], or the message of why it does not hold.
     *
     * @return array{string|int|float|list<string>|list<int>|null, string|null}|string
     */
    private static function answer(Question $question, mixed $answer): array|string
    {
        return match ($question->type) {
            QuestionType::SingleChoice => self::single($question, $answer),
            QuestionType::MultipleChoice => self::multiple($question, $answer),
            QuestionType::Scale => self::integerIn($answer, 1, 5) ? [$answer, null] : 'Elija un valor de 1 a 5.',
            QuestionType::Recommend => self::integerIn($answer, 0, 10) ? [$answer, null] : 'Elija un valor de 0 a 10.',
            QuestionType::Matrix => self::matrix($question, $answer),
            QuestionType::ShortText => self::text($answer, self::SHORT_TEXT),
            QuestionType::LongText => self::text($answer, self::LONG_TEXT),
            QuestionType::YesNo => $answer === 'yes' || $answer === 'no' ? [$answer, null] : 'Responda sí o no.',
            QuestionType::Number => self::number($question, $answer),
            QuestionType::Date => self::isDate($answer) ? [$answer, null] : 'Escriba una fecha válida.',
            QuestionType::Info => [null, null],
        };
    }

    /** @return array{int|float, null}|string */
    private static function number(Question $question, mixed $answer): array|string
    {
        if (! is_int($answer) && ! (is_float($answer) && is_finite($answer))) {
            return 'Escriba un número.';
        }
        [$min, $max] = [$question->min, $question->max];
        if (($min === null || $answer >= $min) && ($max === null || $answer <= $max)) {
            return [$answer, null];
        }

        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $max === null => "Escriba un número de {$min} o más.",
            $min === null => "Escriba un número de {$max} o menos.",
            $min === $max => "Escriba el número {$min}.",
            default => "Escriba un número de {$min} a {$max}.",
        };
    }

    /** @phpstan-assert-if-true int $value */
    private static function integerIn(mixed $value, int $min, int $max): bool
    {
        return is_int($value) && $value >= $min && $value <= $max;
    }

    /** @phpstan-assert-if-true string $value */
    private static function isDate(mixed $value): bool
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts) !== 1) {
            return false;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    /** @return array{null, string}|string */
    private static function text(mixed $answer, int $max): array|string
    {
        if (! is_string($answer)) {
            return 'Escriba su respuesta.';
        }
        $text = trim($answer);

        return mb_strlen($text) <= $max ? [null, $text] : "Use como máximo {$max} caracteres.";
    }

    /**
     * Whether the answer is «Otra»: `{"other": "…"}` (its text may come as null, ConvertEmptyStringsToNull).
     *
     * @phpstan-assert-if-true array{other: mixed} $answer
     */
    private static function isOther(mixed $answer): bool
    {
        return is_array($answer) && array_keys($answer) === ['other'];
    }

    /** @return array{string, string}|string */
    private static function other(Question $question, mixed $text): array|string
    {
        if (! $question->allowOther) {
            return self::NO_OTHER;
        }
        $checked = is_string($text) && trim($text) !== '' ? self::text($text, self::SHORT_TEXT) : self::OTHER_TEXT;

        return is_string($checked) ? $checked : [self::OTHER, $checked[1]];
    }

    /** @return array{string, string|null}|string */
    private static function single(Question $question, mixed $answer): array|string
    {
        if (self::isOther($answer)) {
            return self::other($question, $answer['other']);
        }

        return is_string($answer) && in_array($answer, $question->options, true) ? [$answer, null] : self::CHOOSE;
    }

    /** @return array{list<string>, string|null}|string */
    private static function multiple(Question $question, mixed $answer): array|string
    {
        if (! is_array($answer) || ! array_is_list($answer)) {
            return self::CHOOSE;
        }

        $values = [];
        $text = null;
        foreach ($answer as $item) {
            $checked = self::single($question, $item);
            if (is_string($checked)) {
                return $checked;
            }
            if (in_array($checked[0], $values, true)) {
                return 'No repita opciones.';
            }
            $values[] = $checked[0];
            $text ??= $checked[1];
        }

        return [$values, $text];
    }

    /** @return array{list<int>, null}|string */
    private static function matrix(Question $question, mixed $answer): array|string
    {
        $message = 'Responda cada afirmación con un valor de 1 a 5.';
        if (! is_array($answer) || ! array_is_list($answer) || count($answer) !== count($question->rows)) {
            return $message;
        }

        $values = [];
        foreach ($answer as $value) {
            if (! self::integerIn($value, 1, 5)) {
                return $message;
            }
            $values[] = $value;
        }

        return [$values, null];
    }
}
