<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Enums;

/** How strongly an acta proves who signed: a key the person holds (strong), or a badge and its PIN on a shared tablet (medium). */
enum EvidenceLevel: string
{
    case Strong = 'strong';
    case Medium = 'medium';
}
