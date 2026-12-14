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
}
