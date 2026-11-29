<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Definition;

use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Enums\SurveyMode;

/**
 * What a version asks: its sections with their questions and rules, the fields each application fills in, and its main
 * question (a recommendation, scale or matrix; by default the first recommendation) with an optional goal on that question's
 * scale: the index from -100 to 100, or a favorable share from 0 to 100. A definition saved before the main question existed
 * reads both as null: the first recommendation, without a goal. Read only
 * through fromArray(), which checks it whole against the survey's mode; resources/js/lib/survey-definition.ts is its
 * mirror for the builder, held to the same cases by tests/Fixtures/surveys/definitions.
 */
final readonly class SurveyDefinition
{
    /**
     * @param  list<Section>  $sections
     * @param  list<ApplicationField>  $fields
     */
    private function __construct(private array $sections, private array $fields, private ?string $mainQuestionKey, private ?int $goal) {}

    /**
     * @param  array<array-key, mixed>  $raw
     *
     * @throws DefinitionError with every error by path
     */
    public static function fromArray(array $raw, SurveyMode $mode): self
    {
        $errors = [];
        $sections = self::sectionsFrom($raw['sections'] ?? null, $mode, $errors);
        // A main question or goal on questions that have their own errors says nothing new.
        $main = $errors === [] ? self::mainFrom($raw, $sections, $errors) : [null, null];
        $fields = self::fieldsFrom($raw['fields'] ?? null, $errors);

        if ($errors !== []) {
            throw new DefinitionError($errors);
        }

        return new self($sections, $fields, ...$main);
    }

    /** @return list<Section> */
    public function sections(): array
    {
        return $this->sections;
    }

    /** @return list<Question> every question in order, info blocks included */
    public function questions(): array
    {
        return array_merge(...array_map(fn (Section $section): array => $section->questions, $this->sections));
    }

    /** @return list<ApplicationField> */
    public function fields(): array
    {
        return $this->fields;
    }

    /** The question the results lead with: the one chosen, or the first recommendation; null without either. */
    public function mainQuestion(): ?Question
    {
        return self::resolveMain($this->questions(), $this->mainQuestionKey);
    }

    /** The goal of the main question, on its scale; null without one. */
    public function goal(): ?int
    {
        return $this->goal;
    }

    public function question(string $key): ?Question
    {
        foreach ($this->questions() as $question) {
            if ($question->key === $key) {
                return $question;
            }
        }

        return null;
    }

    /**
     * The keys of the sections these answers show, in order. A rule holds only when the section of its question is shown
     * too: an answer left in a hidden section shows nothing.
     *
     * @param  array<array-key, mixed>  $answers
     * @return list<string>
     */
    public function visibleSections(array $answers): array
    {
        $visible = [];
        $shownQuestions = [];
        foreach ($this->sections as $section) {
            $rule = $section->visibleWhen;
            if ($rule === null || (isset($shownQuestions[$rule->questionKey]) && ($answers[$rule->questionKey] ?? null) === $rule->equals)) {
                $visible[] = $section->key;
                foreach ($section->questions as $question) {
                    $shownQuestions[$question->key] = true;
                }
            }
        }

        return $visible;
    }

    /** @return array{sections: list<array<string, mixed>>, fields: list<array{key: string, label: string, required: bool}>, mainQuestionKey: string|null, goal: int|null} */
    public function toArray(): array
    {
        return [
            'sections' => array_map(fn (Section $section): array => $section->toArray(), $this->sections),
            'fields' => array_map(fn (ApplicationField $field): array => $field->toArray(), $this->fields),
            'mainQuestionKey' => $this->mainQuestionKey,
            'goal' => $this->goal,
        ];
    }

    /**
     * The main question as chosen (null: the first recommendation) and its goal.
     *
     * @param  array<array-key, mixed>  $raw
     * @param  list<Section>  $sections
     * @param  array<string, string>  $errors
     * @return array{string|null, int|null}
     */
    private static function mainFrom(array $raw, array $sections, array &$errors): array
    {
        $key = $raw['mainQuestionKey'] ?? null;
        $goal = $raw['goal'] ?? null;
        if ($key !== null && ! is_string($key)) {
            $errors['mainQuestionKey'] = Raw::MALFORMED;

            return [null, null];
        }
        $questions = array_merge(...array_map(fn (Section $section): array => $section->questions, $sections));
        $main = self::resolveMain($questions, $key);
        if ($key !== null && $main === null) {
            $errors['mainQuestionKey'] = 'Elige una pregunta de recomendación, escala o matriz.';

            return [null, null];
        }
        if ($goal === null) {
            return [$key, null];
        }
        if (! is_int($goal)) {
            $errors['goal'] = Raw::MALFORMED;
        } elseif ($main === null) {
            $errors['goal'] = 'Elige la pregunta principal antes de la meta.';
        } elseif ($main->type === QuestionType::Recommend && ($goal < -100 || $goal > 100)) {
            $errors['goal'] = 'La meta del índice va de -100 a 100.';
        } elseif ($main->type !== QuestionType::Recommend && ($goal < 0 || $goal > 100)) {
            $errors['goal'] = 'La meta va de 0 a 100 % favorable.';
        }

        return [$key, is_int($goal) ? $goal : null];
    }

    /** @param  list<Question>  $questions */
    private static function resolveMain(array $questions, ?string $key): ?Question
    {
        foreach ($questions as $question) {
            $fits = $key === null
                ? $question->type === QuestionType::Recommend
                : $question->key === $key && in_array($question->type, [QuestionType::Recommend, QuestionType::Scale, QuestionType::Matrix], true);
            if ($fits) {
                return $question;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $errors
     * @return list<Section>
     */
    private static function sectionsFrom(mixed $value, SurveyMode $mode, array &$errors): array
    {
        $rawSections = Raw::list($value);
        if ($rawSections === null || $rawSections === []) {
            $errors['sections'] = $rawSections === null ? Raw::MALFORMED : 'Agrega al menos una sección.';

            return [];
        }

        $sections = [];
        $earlier = [];
        $unreadable = [];
        $sectionKeys = [];
        foreach ($rawSections as $index => $rawSection) {
            $path = "sections.{$index}";
            $section = Section::parse($rawSection, $path, $mode, $errors);
            if ($section !== null) {
                $rule = $section->visibleWhen;
                // A rule on a question that already has its own error says nothing new.
                if ($rule !== null && ! isset($unreadable[$rule->questionKey])) {
                    $rule->check($earlier, "{$path}.visibleWhen", $errors);
                }
                self::claimKey($section->key, "{$path}.key", $sectionKeys, $errors);
                foreach ($section->questions as $questionIndex => $question) {
                    if (isset($earlier[$question->key])) {
                        $errors["{$path}.questions.{$questionIndex}.key"] = Raw::REPEATED_KEY;
                    }
                    $earlier[$question->key] ??= $question;
                }
                $sections[] = $section;
            }
            foreach (self::rawQuestionKeys($rawSection) as $key) {
                if (! isset($earlier[$key])) {
                    $unreadable[$key] = true;
                }
            }
        }

        return $sections;
    }

    /**
     * @param  array<string, string>  $errors
     * @return list<ApplicationField>
     */
    private static function fieldsFrom(mixed $value, array &$errors): array
    {
        $rawFields = Raw::list($value);
        if ($rawFields === null || count($rawFields) > ApplicationField::MAX) {
            $errors['fields'] = $rawFields === null ? Raw::MALFORMED : 'Puedes agregar hasta 5 campos.';

            return [];
        }

        $fields = [];
        $keys = [];
        foreach ($rawFields as $index => $rawField) {
            $field = ApplicationField::parse($rawField, "fields.{$index}", $errors);
            if ($field !== null) {
                self::claimKey($field->key, "fields.{$index}.key", $keys, $errors);
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /** @return list<string> the keys its raw questions claim, readable or not */
    private static function rawQuestionKeys(mixed $rawSection): array
    {
        $questions = Raw::list(Raw::record($rawSection)['questions'] ?? null) ?? [];

        return array_values(array_filter(array_map(fn (mixed $question): mixed => is_array($question) ? ($question['key'] ?? null) : null, $questions), is_string(...)));
    }

    /**
     * @param  array<string, true>  $taken
     * @param  array<string, string>  $errors
     */
    private static function claimKey(string $key, string $path, array &$taken, array &$errors): void
    {
        if (isset($taken[$key])) {
            $errors[$path] = Raw::REPEATED_KEY;
        }
        $taken[$key] = true;
    }
}
