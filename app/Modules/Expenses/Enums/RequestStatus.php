<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Enums;

/**
 * Where a request stands (diseño §5.3 and §5.4): with a manager of its chain, with accounting, released (an advance whose
 * money was given and waits for its proof), in review of its receipts, approved (a reimbursement to pay), settled,
 * rejected or cancelled.
 */
enum RequestStatus: string
{
    case AwaitingManager = 'awaiting_manager';
    case AwaitingAccounting = 'awaiting_accounting';
    case Released = 'released';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Settled = 'settled';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingManager => 'Con su jefe',
            self::AwaitingAccounting => 'Con contabilidad',
            self::Released => 'Entregado',
            self::InReview => 'En revisión',
            self::Approved => 'Aprobada',
            self::Settled => 'Liquidada',
            self::Rejected => 'Rechazada',
            self::Cancelled => 'Cancelada',
        };
    }

    /** As the person and the panel read it: an approved advance waits for what was left over to be returned. */
    public function labelFor(RequestKind $kind): string
    {
        return $this === self::Approved && $kind === RequestKind::Advance ? 'Por devolver' : $this->label();
    }

    /**
     * Where a request goes once its managers are done (diseño §5.1): an advance to have its money released, a
     * reimbursement straight to the review of its receipts, never released.
     */
    public static function withAccounting(RequestKind $kind): self
    {
        return $kind === RequestKind::Advance ? self::AwaitingAccounting : self::InReview;
    }

    /**
     * An advance in these is open, not resolved: asked for and not answered yet, its money given and not proven yet, or what
     * was left over not returned yet (approved). With the block of the company on, the person cannot ask for another.
     *
     * @return list<self>
     */
    public static function openAdvance(): array
    {
        return [self::AwaitingManager, self::AwaitingAccounting, self::Released, self::InReview, self::Approved];
    }
}
