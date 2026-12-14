<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Enums;

/**
 * How a request was settled (C-29): what accounting may undo of it depends on it. A payment and a confirmed return go back
 * a step, an advance proven to the cent reopens; one resolved as overdue or cancelled by the person never does.
 */
enum SettledBy: string
{
    case Paid = 'paid';
    case Returned = 'returned';
    case Proven = 'proven';
    case Overdue = 'overdue';
    case Cancelled = 'cancelled';
}
