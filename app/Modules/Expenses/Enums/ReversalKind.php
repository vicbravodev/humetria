<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Enums;

/** Which decision of accounting was undone (C-29): it goes back one step, with its reason kept for accounting alone. */
enum ReversalKind: string
{
    case Receipt = 'receipt';
    case Payment = 'payment';
    case Return = 'return';
    case Release = 'release';
    case Rejection = 'rejection';

    /** What the history of the panel says was undone. */
    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Revisión de comprobante',
            self::Payment => 'Pago',
            self::Return => 'Devolución',
            self::Release => 'Entrega del anticipo',
            self::Rejection => 'Rechazo',
        };
    }
}
