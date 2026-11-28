<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Enums;

/** Whether a survey keeps who answered: anonymous (never) or identified (always), frozen at its first launch. */
enum SurveyMode: string
{
    case Anonymous = 'anonymous';
    case Identified = 'identified';
}
