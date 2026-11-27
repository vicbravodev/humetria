<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** Where the job is done. */
enum WorkMode: string
{
    case Onsite = 'onsite';
    case Hybrid = 'hybrid';
    case Remote = 'remote';
}
