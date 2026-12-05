<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Exceptions;

use RuntimeException;

/** A day with overtime whose minutes are no longer those RH read (DecideOvertime): it is read again, not decided. */
final class OvertimeChanged extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The day with overtime changed since it was read.');
    }
}
