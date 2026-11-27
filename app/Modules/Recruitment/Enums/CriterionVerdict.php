<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** What the evidence of a CV says of one requirement. */
enum CriterionVerdict: string
{
    case Meets = 'meets';
    case Partial = 'partial';
    case DoesNotMeet = 'does_not_meet';
    case NoData = 'no_data';
}
