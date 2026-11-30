<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Definition;

use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Enums\SurveyMode;

/** One screen of a survey: a title (may be empty), its questions and, optionally, the rule that shows it. */
final readonly class Section
{
    /** @param  list<Question>  $questions */
    public function __construct(
        public string $key,
        public string $title,
        public ?VisibilityRule $visibleWhen,
        public array $questions,
    ) {}

    /**
     * The section at $path (with the errors of its parts added), or null when it has no key or title to stand on. Its rule is checked by the definition.
     *
     * @param  array<string, string>  $errors
     */
    public static function parse(mixed $value, string $path, SurveyMode $mode, array &$errors): ?self
    {
        $raw = Raw::record($value);
        $rawQuestions = Raw::list($raw['questions'] ?? null);
        if ($raw === null || $rawQuestions === null) {
            $errors[$raw === null ? $path : "{$path}.questions"] = Raw::MALFORMED;

            return null;
        }

        $key = $raw['key'] ?? null;
        // Null is an empty title: ConvertEmptyStringsToNull turns '' into null on the way in.
        $title = Raw::string($raw['title'] ?? '');
        if (! Raw::isKey($key, 's')) {
            $errors["{$path}.key"] = Raw::INVALID_KEY;
        }
        if ($title === null) {
            $errors["{$path}.title"] = Raw::MALFORMED;
        }

        $questions = [];
        foreach ($rawQuestions as $index => $rawQuestion) {
            $questions[] = Question::parse($rawQuestion, "{$path}.questions.{$index}", $mode, $errors);
        }
        $asks = array_filter($rawQuestions, fn (mixed $question): bool => ! is_array($question) || ($question['type'] ?? null) !== QuestionType::Info->value);
        if ($asks === []) {
            $errors["{$path}.questions"] = 'Agrega al menos una pregunta a la sección.';
        }
        $visibleWhen = VisibilityRule::parse($raw['visibleWhen'] ?? null, "{$path}.visibleWhen", $errors);

        // Kept with its valid questions even when some fail: the rules of later sections still find them.
        return is_string($key) && $title !== null ? new self($key, $title, $visibleWhen, array_values(array_filter($questions))) : null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'title' => $this->title,
            'visibleWhen' => $this->visibleWhen?->toArray(),
            'questions' => array_map(fn (Question $question): array => $question->toArray(), $this->questions),
        ];
    }
}
