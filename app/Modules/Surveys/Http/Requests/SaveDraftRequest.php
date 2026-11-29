<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The definition the builder saves, as JSON so each value keeps its type. Its size is capped before SurveyDefinition reads
 * it (in one pass, so an oversized one costs little); what it says is SaveDraft's to check.
 */
final class SaveDraftRequest extends FormRequest
{
    use ManagesSurvey;

    public const int MAX_SECTIONS = 30;

    public const int MAX_QUESTIONS = 60;

    public const int MAX_TITLE = 300;

    public const int MAX_OPTION = 120;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'definition' => ['required', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                $problem = $this->isJson() ? self::oversize(is_array($value) ? $value : []) : 'Guarda la encuesta desde el constructor.';
                if ($problem !== null) {
                    $fail($problem);
                }
            }],
        ];
    }

    /** @return array<array-key, mixed> */
    public function definition(): array
    {
        $definition = $this->input('definition');

        return is_array($definition) ? $definition : [];
    }

    /** @param  array<array-key, mixed>  $definition */
    private static function oversize(array $definition): ?string
    {
        $sections = self::listIn($definition, 'sections');
        $questions = 0;
        $titles = array_map(fn (mixed $field): mixed => is_array($field) ? ($field['label'] ?? null) : null, self::listIn($definition, 'fields'));
        $options = [];
        foreach ($sections as $section) {
            $section = is_array($section) ? $section : [];
            $titles[] = $section['title'] ?? null;
            foreach (self::listIn($section, 'questions') as $question) {
                $question = is_array($question) ? $question : [];
                $questions++;
                $titles = [...$titles, $question['title'] ?? null, ...self::listIn($question, 'scaleLabels')];
                $options = [...$options, ...self::listIn($question, 'options'), ...self::listIn($question, 'rows')];
            }
        }

        return match (true) {
            count($sections) > self::MAX_SECTIONS => 'Una encuesta lleva hasta '.self::MAX_SECTIONS.' secciones.',
            $questions > self::MAX_QUESTIONS => 'Una encuesta lleva hasta '.self::MAX_QUESTIONS.' preguntas.',
            self::longest($titles) > self::MAX_TITLE => 'Cada título o etiqueta lleva hasta '.self::MAX_TITLE.' caracteres.',
            self::longest($options) > self::MAX_OPTION => 'Cada opción o afirmación lleva hasta '.self::MAX_OPTION.' caracteres.',
            default => null,
        };
    }

    /**
     * @param  array<array-key, mixed>  $record
     * @return array<array-key, mixed>
     */
    private static function listIn(array $record, string $key): array
    {
        return is_array($record[$key] ?? null) ? $record[$key] : [];
    }

    /** @param  array<array-key, mixed>  $values */
    private static function longest(array $values): int
    {
        return max([0, ...array_map(fn (mixed $value): int => is_string($value) ? mb_strlen($value) : 0, $values)]);
    }
}
