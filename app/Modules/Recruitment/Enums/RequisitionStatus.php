<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** Where the opening a manager asked for stands. */
enum RequisitionStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
}
