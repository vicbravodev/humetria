<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** What became of an application: active while it moves through the stages. */
enum Disposition: string
{
    case Active = 'active';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
    case Hired = 'hired';
}
