<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Enums;

/** Where an application stands: being prepared, launched to open on a later day, taking answers, or closed for good. */
enum ApplicationStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Open = 'open';
    case Closed = 'closed';
}
