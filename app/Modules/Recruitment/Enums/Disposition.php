<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** What became of an application: active while it moves through the stages; closed when its vacancy closed first. */
enum Disposition: string
{
    case Active = 'active';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
    case Hired = 'hired';
    case Closed = 'closed';
}
