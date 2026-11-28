<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Definition;

use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Enums\SurveyMode;

/** One question of a version (or an info block), identified across versions by its key. */
final readonly class Question
{
    public const string IDENTIFIED_ONLY_TYPE = 'Este tipo de pregunta solo está disponible en encuestas identificadas.';

    public const string IDENTIFIED_ONLY_OTHER = '«Otra» solo está disponible en encuestas identificadas.';

    /**
     * @param  list<string>  $options  single and multiple choice only
     * @param  list<string>  $rows  matrix only
     * @param  array{string, string}|null  $scaleLabels  scale and matrix only: the labels of 1 and of 5
     */
    public function __construct(
        public string $key,
        public QuestionType $type,
        public string $title,
        public bool $required,
        public array $options,
        public array $rows,
        public ?array $scaleLabels,
        public bool $allowOther,
    ) {}

    /**
     * The question at $path, or null (with its errors added) when it does not hold.
     *
     * @param  array<string, string>  $errors
     */
    public static function parse(mixed $value, string $path, SurveyMode $mode, array &$errors): ?self
    {
        $raw = Raw::record($value);
        if ($raw === null) {
            $errors[$path] = Raw::MALFORMED;

            return null;
        }
        $type = is_string($raw['type'] ?? null) ? QuestionType::tryFrom($raw['type']) : null;
        if ($type === null) {
            $errors["{$path}.type"] = 'El tipo de pregunta no es válido.';

            return null;
        }

        $before = count($errors);
        $key = $raw['key'] ?? null;
        $title = Raw::text($raw['title'] ?? null);
        $required = $raw['required'] ?? null;
        if (! Raw::isKey($key, 'q')) {
            $errors["{$path}.key"] = Raw::INVALID_KEY;
        }
        if (! $type->allowedIn($mode)) {
            $errors["{$path}.type"] = self::IDENTIFIED_ONLY_TYPE;
        }
        if ($title === null) {
            $errors["{$path}.title"] = Raw::EMPTY_TEXT;
        }
        if (! is_bool($required)) {
            $errors["{$path}.required"] = Raw::MALFORMED;
        } elseif ($required && $type === QuestionType::Info) {
            $errors["{$path}.required"] = 'Un bloque informativo no puede ser obligatorio.';
        }

        $options = self::hasOptions($type) ? Raw::distinctTexts($raw['options'] ?? null, "{$path}.options", [2, 20, 'Agrega de 2 a 20 opciones.', 'Hay opciones repetidas.'], $errors) : [];
        $allowOther = self::hasOptions($type) ? self::allowOther($raw['allowOther'] ?? null, "{$path}.allowOther", $mode, $errors) : false;
        $rows = $type === QuestionType::Matrix ? Raw::distinctTexts($raw['rows'] ?? null, "{$path}.rows", [2, 15, 'Agrega de 2 a 15 afirmaciones.', 'Hay afirmaciones repetidas.'], $errors) : [];
        $scaleLabels = self::hasScale($type) ? self::scaleLabels($raw['scaleLabels'] ?? null, "{$path}.scaleLabels", $errors) : null;

        if (count($errors) !== $before || ! is_string($key) || $title === null || ! is_bool($required)) {
            return null;
        }

        return new self($key, $type, $title, $required, $options, $rows, $scaleLabels, $allowOther);
    }

    /** Whether its answers can be compared with the other's across versions: the wording and labels may change, not what is counted («Otra» included). */
    public function comparableWith(self $other): bool
    {
        return $this->key === $other->key
            && $this->type === $other->type
            && $this->options === $other->options
            && $this->allowOther === $other->allowOther
            && $this->rows === $other->rows;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $array = ['key' => $this->key, 'type' => $this->type->value, 'title' => $this->title, 'required' => $this->required];
        if (self::hasOptions($this->type)) {
            $array += ['options' => $this->options, 'allowOther' => $this->allowOther];
        }
        if ($this->type === QuestionType::Matrix) {
            $array['rows'] = $this->rows;
        }
        if (self::hasScale($this->type)) {
            $array['scaleLabels'] = $this->scaleLabels;
        }

        return $array;
    }

    private static function hasOptions(QuestionType $type): bool
    {
        return $type === QuestionType::SingleChoice || $type === QuestionType::MultipleChoice;
    }

    private static function hasScale(QuestionType $type): bool
    {
        return $type === QuestionType::Scale || $type === QuestionType::Matrix;
    }

    /** @param  array<string, string>  $errors */
    private static function allowOther(mixed $value, string $path, SurveyMode $mode, array &$errors): bool
    {
        if (! is_bool($value)) {
            $errors[$path] = Raw::MALFORMED;

            return false;
        }
        if ($value && $mode === SurveyMode::Anonymous) {
            $errors[$path] = self::IDENTIFIED_ONLY_OTHER;
        }

        return $value;
    }

    /**
     * @param  array<string, string>  $errors
     * @return array{string, string}|null
     */
    private static function scaleLabels(mixed $value, string $path, array &$errors): ?array
    {
        $labels = Raw::list($value);
        $low = Raw::text($labels[0] ?? null);
        $high = Raw::text($labels[1] ?? null);
        if ($labels === null || count($labels) !== 2 || $low === null || $high === null) {
            $errors[$path] = 'Escribe las dos etiquetas de la escala.';

            return null;
        }

        return [$low, $high];
    }
}
