<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Definition;

use App\Modules\Surveys\Enums\QuestionType;

/** «Show this section only if question X was answered Y»: X is a single choice or yes/no question of an earlier section. */
final readonly class VisibilityRule
{
    public function __construct(public string $questionKey, public string $equals) {}

    /**
     * The rule at $path, or null when the section has none (with an error added when it is malformed).
     *
     * @param  array<string, string>  $errors
     */
    public static function parse(mixed $value, string $path, array &$errors): ?self
    {
        if ($value === null) {
            return null;
        }

        $raw = Raw::record($value);
        if ($raw === null || ! is_string($raw['questionKey'] ?? null) || ! is_string($raw['equals'] ?? null)) {
            $errors[$path] = Raw::MALFORMED;

            return null;
        }

        return new self($raw['questionKey'], $raw['equals']);
    }

    /**
     * Checks the rule against the questions of the sections before its own.
     *
     * @param  array<string, Question>  $earlier
     * @param  array<string, string>  $errors
     */
    public function check(array $earlier, string $path, array &$errors): void
    {
        $question = $earlier[$this->questionKey] ?? null;
        if ($question === null) {
            $errors[$path] = 'La regla debe usar una pregunta de una sección anterior.';
        } elseif ($question->type !== QuestionType::SingleChoice && $question->type !== QuestionType::YesNo) {
            $errors[$path] = 'La regla solo puede usar una pregunta de opción única o de sí/no.';
        } elseif (! in_array($this->equals, $question->type === QuestionType::YesNo ? ['yes', 'no'] : $question->options, true)) {
            $errors["{$path}.equals"] = 'Elige una respuesta de esa pregunta.';
        }
    }

    /** @return array{questionKey: string, equals: string} */
    public function toArray(): array
    {
        return ['questionKey' => $this->questionKey, 'equals' => $this->equals];
    }
}
