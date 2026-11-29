<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** The sources the platform records on its own: an application from the careers page, and one from inside the company. */
enum SystemSource: string
{
    case CareersPage = 'careers_page';
    case InternalCandidate = 'internal_candidate';
}
