<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Enums;

/**
 * What a person asks for (diseño §5.1): an advance, the money before spending it, proven afterwards; or a reimbursement of
 * what they already spent, each line with its receipt.
 */
enum RequestKind: string
{
    case Advance = 'advance';
    case Reimbursement = 'reimbursement';

    public function label(): string
    {
        return match ($this) {
            self::Advance => 'Anticipo',
            self::Reimbursement => 'Reembolso',
        };
    }
}
