<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Enums;

/** A line estimated when an advance is asked, or actual: what was spent, with its receipt. */
enum LinePhase: string
{
    case Estimate = 'estimate';
    case Actual = 'actual';
}
