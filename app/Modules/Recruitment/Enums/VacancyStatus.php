<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** Where a vacancy stands: only an open one takes applications. */
enum VacancyStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Paused = 'paused';
    case Closed = 'closed';
}
