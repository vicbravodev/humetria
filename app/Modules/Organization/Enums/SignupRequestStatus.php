<?php

declare(strict_types=1);

namespace App\Modules\Organization\Enums;

/**
 * Where a request someone sent from a signup link stands: it waits for RH, or RH approved it (the person is an employee now)
 * or rejected it (nobody is told).
 */
enum SignupRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
