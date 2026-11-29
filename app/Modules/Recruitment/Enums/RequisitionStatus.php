<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** Where the opening a manager asked for stands. */
enum RequisitionStatus: string
{
    case Pending = 'pending';
    /** RH sent it back with what to change: the manager edits it in their portal and sends it again. */
    case ChangesRequested = 'changes_requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
}
