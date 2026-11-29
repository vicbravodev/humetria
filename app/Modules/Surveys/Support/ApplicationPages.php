<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Surveys\Models\Survey;
use App\Modules\Tenancy\Contracts\GroupMinimums;

/**
 * What the pages of one application send to the browser: the form of a new one and the page of one already made. Counts
 * and states, never an answer, nor who answered, nor when.
 */
final readonly class ApplicationPages
{
    public function __construct(private GroupMinimums $minimums) {}

    /**
     * The form of a new application of a survey the person manages: the fields of its latest version (the one it applies),
     * which of them are required, the first day it may open and the minimums an anonymous one will keep.
     *
     * @return array<string, mixed>
     */
    public function create(Survey $survey): array
    {
        $version = $survey->versions()->orderByDesc('number')->firstOrFail();

        return [
            'survey' => ['id' => $survey->id, 'name' => $survey->name, 'mode' => $survey->mode->value],
            'version' => $version->number,
            'fields' => self::fields($version->definition),
            'today' => SurveyClock::today()->toDateString(),
            'minGroup' => $this->minimums->current(),
            'minRecommend' => config()->integer('surveys.min_recommend'),
            'minComments' => config()->integer('surveys.min_comments'),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $definition
     * @return list<array{key: string, label: string, required: bool}>
     */
    private static function fields(array $definition): array
    {
        $fields = [];
        foreach (is_array($definition['fields'] ?? null) ? $definition['fields'] : [] as $field) {
            if (is_array($field) && is_string($field['key'] ?? null) && is_string($field['label'] ?? null)) {
                $fields[] = ['key' => $field['key'], 'label' => $field['label'], 'required' => ($field['required'] ?? false) === true];
            }
        }

        return $fields;
    }
}
