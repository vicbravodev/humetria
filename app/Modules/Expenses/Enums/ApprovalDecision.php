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

    /** What happened, as the panel's history of a request says it. */
    public function label(): string
    {
        return match ($this) {
            self::Approved => 'Aprobó',
            self::Rejected => 'Rechazó',
            self::Skipped => 'Se saltó (ausente o inactivo)',
            self::Escalated => 'Pasó al siguiente (sin respuesta)',
        };
    }
}
