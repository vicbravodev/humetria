<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Enums;

/** What happened to a step of the chain: its manager approved or rejected it, or it moved on without them. */
enum ApprovalDecision: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Skipped = 'skipped';
    case Escalated = 'escalated';
}
