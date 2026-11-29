<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** The overall call of an interviewer, with no middle point. */
enum Recommendation: string
{
    case StrongNo = 'strong_no';
    case No = 'no';
    case Yes = 'yes';
    case StrongYes = 'strong_yes';
}
