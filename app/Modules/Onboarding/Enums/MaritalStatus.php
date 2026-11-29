<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Enums;

/** The marital status art. 25 fr. I asks for the contract, as the person says it. */
enum MaritalStatus: string
{
    case Single = 'single';
    case Married = 'married';
    case FreeUnion = 'free_union';
    case Divorced = 'divorced';
    case Widowed = 'widowed';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Soltero(a)',
            self::Married => 'Casado(a)',
            self::FreeUnion => 'Unión libre',
            self::Divorced => 'Divorciado(a)',
            self::Widowed => 'Viudo(a)',
        };
    }
}
