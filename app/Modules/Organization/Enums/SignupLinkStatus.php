<?php

declare(strict_types=1);

namespace App\Modules\Organization\Enums;

/**
 * Where a signup link stands: open takes requests, paused keeps its address but takes none for now, closed is over for good.
 * An open link whose date passed takes none either: it is expired until RH renews it or closes it.
 */
enum SignupLinkStatus: string
{
    case Open = 'open';
    case Paused = 'paused';
    case Closed = 'closed';

    /** As the list of links names it. */
    public function label(): string
    {
        return match ($this) {
            self::Open => 'Activo',
            self::Paused => 'Pausado',
            self::Closed => 'Cerrado',
        };
    }
}
