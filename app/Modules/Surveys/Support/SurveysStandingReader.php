<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Surveys\Contracts\SurveysStanding;
use App\Modules\Surveys\Data\SurveysSummary;

/** The standing of the surveys of the current company. There are no surveys yet: it counts nothing until they exist. */
final class SurveysStandingReader implements SurveysStanding
{
    public function for(int $userId): SurveysSummary
    {
        return new SurveysSummary(0, null, 0, 0, null);
    }
}
