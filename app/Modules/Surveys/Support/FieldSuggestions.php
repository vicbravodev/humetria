<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use Illuminate\Support\Str;

/**
 * The values a field already took in the applications of one survey (the instructors, the client companies…), for the
 * field that offers them while typing: each once, by name, the ones with what was typed (case and accents aside).
 */
final class FieldSuggestions
{
    public const int LIMIT = 10; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @return list<string> */
    public static function for(Survey $survey, string $field, string $typed): array
    {
        $like = '%'.addcslashes(Str::ascii(trim($typed)), '\\%_').'%';

        $values = Application::query()
            ->where('survey_id', $survey->id)
            ->whereRaw('unaccent(field_values ->> ?) ilike ?', [$field, $like])
            ->selectRaw('field_values ->> ? as value', [$field])
            ->distinct()
            ->orderBy('value')
            ->limit(self::LIMIT)
            ->toBase()
            ->pluck('value')
            ->all();

        return array_values(array_filter($values, is_string(...)));
    }
}
