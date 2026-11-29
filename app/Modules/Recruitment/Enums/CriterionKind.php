<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** Whether a requirement of the profile is indispensable or only wanted. */
enum CriterionKind: string
{
    case Required = 'required';
    case Preferred = 'preferred';
}
