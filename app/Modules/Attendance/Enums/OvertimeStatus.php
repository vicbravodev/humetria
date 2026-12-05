<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Enums;

/** Where a day with overtime stands when the company asks to authorize it (criterio 2.10). */
enum OvertimeStatus: string
{
    case Pending = 'pending';
    case Authorized = 'authorized';
    case NotAuthorized = 'not_authorized';
}
