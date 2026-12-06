<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Enums;

/** What RH decided of a day with overtime (criterio 2.10): the whole day, never a part. */
enum OvertimeVerdict: string
{
    case Authorized = 'authorized';
    case NotAuthorized = 'not_authorized';

    /** The status a day takes while this decision is in force. */
    public function status(): OvertimeStatus
    {
        return match ($this) {
            self::Authorized => OvertimeStatus::Authorized,
            self::NotAuthorized => OvertimeStatus::NotAuthorized,
        };
    }
}
