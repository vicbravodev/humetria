<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** The ARCO right a candidate exercises (LFPDPPP). */
enum DataRequestType: string
{
    case Access = 'access';
    case Rectification = 'rectification';
    case Cancellation = 'cancellation';
    case Opposition = 'opposition';
}
