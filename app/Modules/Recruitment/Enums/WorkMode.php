<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** Where the job is done. */
enum WorkMode: string
{
    case Onsite = 'onsite';
    case Hybrid = 'hybrid';
    case Remote = 'remote';

    /** As the public page writes it. */
    public function label(): string
    {
        return match ($this) {
            self::Onsite => 'Presencial',
            self::Hybrid => 'Híbrida',
            self::Remote => 'Remota',
        };
    }
}
