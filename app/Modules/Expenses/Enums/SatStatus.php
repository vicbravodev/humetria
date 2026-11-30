<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Enums;

/** What the SAT said of the CFDI of a line (diseño §5.3): not asked yet, valid, cancelled, unknown to it, or it did not answer. */
enum SatStatus: string
{
    case Pending = 'pending';
    case Valid = 'valid';
    case Cancelled = 'cancelled';
    case NotFound = 'not_found';
    case Unavailable = 'unavailable';
}
