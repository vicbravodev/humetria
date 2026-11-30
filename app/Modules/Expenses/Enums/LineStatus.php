<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Enums;

/** What accounting said of an actual line (diseño §5.4): not reviewed yet, accepted, or rejected with its reason. */
enum LineStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
}
