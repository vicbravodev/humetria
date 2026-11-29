<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Enums;

/** What was done about an advance not proven by its day (diseño §5.6): the platform moves no money, it records the decision. */
enum OverdueResolution: string
{
    case Returned = 'returned';
    case Payroll = 'payroll';
    case Income = 'income';

    public function label(): string
    {
        return match ($this) {
            self::Returned => 'Devolución',
            self::Payroll => 'Descuento por nómina',
            self::Income => 'Ingreso de la persona',
        };
    }
}
