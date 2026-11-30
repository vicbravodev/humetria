<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;

/**
 * The applications of a survey with one value in one of their fields («Instructor = Laura Pérez»), in the order they
 * close. Which of them enter each summed question is decided by ResultsBuilder, question by question.
 */
final readonly class ApplicationPool
{
    /** @param  list<Application>  $applications */
    private function __construct(public Survey $survey, public string $fieldKey, public string $value, public array $applications) {}

    public static function byField(Survey $survey, string $fieldKey, string $value): self
    {
        // As «la anterior» (MainIndicator::previous): two that close the same day go in the order they were made.
        $applications = $survey->applications()->orderBy('closes_on')->orderBy('created_at')->orderBy('id')->get()
            ->filter(fn (Application $application): bool => ($application->field_values[$fieldKey] ?? null) === $value);

        return new self($survey, $fieldKey, $value, array_values($applications->all()));
    }
}
