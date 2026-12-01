<?php

declare(strict_types=1);

namespace App\Modules\Seating\Enums;

/** The step the internal regulation is missing (criterio C-13), in the order they are taken. */
enum RegulationStep: string
{
    case Complete = 'complete';
    case Sign = 'sign';
    case Deposit = 'deposit';
    case Distribute = 'distribute';

    /** What the requirement says is missing. */
    public function missing(): string
    {
        return match ($this) {
            self::Complete => 'Falta completarlo',
            self::Sign => 'Falta firmarlo',
            self::Deposit => 'Falta depositarlo',
            self::Distribute => 'Falta repartirlo',
        };
    }
}
