<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Survey;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A new survey of the company from the latest version of another, in the mode chosen: its own survey, so every section,
 * question and field takes a new key (each rule and the main question, the new key of theirs; the goal stays). Its version 1 is a draft that must fit
 * the new mode, question by question.
 */
final readonly class DuplicateSurvey
{
    public function __construct(private CreateSurvey $create) {}

    /**
     * @throws ValidationException when a question does not fit the mode, or the person is not of the company
     */
    public function handle(Survey $source, string $name, SurveyMode $mode, int $ownerUserId): Survey
    {
        $latest = $source->versions()->orderByDesc('number')->firstOrFail();
        $copy = $this->create->withDefinition($name, $mode, $ownerUserId, self::rekeyed($latest->definition));
        Log::info('surveys.duplicated', ['survey_id' => $copy->id, 'source_id' => $source->id, 'mode' => $mode->value]);

        return $copy;
    }

    /**
     * @param  array<array-key, mixed>  $definition
     * @return array<array-key, mixed>
     */
    private static function rekeyed(array $definition): array
    {
        $renamed = [];
        $sections = [];
        foreach (self::records($definition['sections'] ?? null) as $section) {
            $questions = [];
            foreach (self::records($section['questions'] ?? null) as $question) {
                $key = self::key('q');
                $renamed[self::text($question['key'] ?? null)] = $key;
                $questions[] = [...$question, 'key' => $key];
            }
            // A rule only names a question of an earlier section, renamed by now.
            $rule = $section['visibleWhen'] ?? null;
            $visibleWhen = is_array($rule) ? [...$rule, 'questionKey' => $renamed[self::text($rule['questionKey'] ?? null)] ?? null] : $rule;
            $sections[] = [...$section, 'key' => self::key('s'), 'visibleWhen' => $visibleWhen, 'questions' => $questions];
        }
        $fields = array_map(fn (array $field): array => [...$field, 'key' => self::key('f')], self::records($definition['fields'] ?? null));

        // The main question on its new key, and its goal; neither when the source has none.
        $main = $definition['mainQuestionKey'] ?? null;

        return array_filter(['sections' => $sections, 'fields' => $fields, 'mainQuestionKey' => is_string($main) ? $renamed[$main] ?? null : null, 'goal' => $definition['goal'] ?? null], fn (mixed $value): bool => $value !== null);
    }

    private static function key(string $prefix): string
    {
        return $prefix.'_'.Str::lower(Str::random(8));
    }

    /** @return list<array<array-key, mixed>> */
    private static function records(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
