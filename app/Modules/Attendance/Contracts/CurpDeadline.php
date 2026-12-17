<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Contracts;

use App\Modules\Attendance\Data\CurpDue;

/**
 * The day the current company's record of the working day must name each person by their CURP (Disposiciones de la STPS,
 * Cuarta III), by its size (Transitorio Segundo), for whoever asks for the CURP outside Attendance.
 */
interface CurpDeadline
{
    /** The day and the days left to it; null for a company of up to ten people, which the calendar gives no day. */
    public function current(): ?CurpDue;
}
