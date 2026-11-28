<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** The icons a value of the careers page may carry: a closed list, so the public page draws each one the same way. */
enum CareersValueIcon: string
{
    case Shield = 'shield';
    case Growth = 'growth';
    case Time = 'time';
    case Care = 'care';
    case Team = 'team';
    case Learning = 'learning';
    case Fairness = 'fairness';
    case Ideas = 'ideas';
}
