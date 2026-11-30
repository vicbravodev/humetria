<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Contracts;

use App\Modules\Surveys\Data\SurveysSummary;

/**
 * Where the current company stands with its surveys, counting only what `$userId` may see: counts and states, never the name
 * of a survey, a question, an answer nor a person.
 */
interface SurveysStanding
{
    public function for(int $userId): SurveysSummary;
}
