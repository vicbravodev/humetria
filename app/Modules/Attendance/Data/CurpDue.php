<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Data;

/**
 * The day the record must carry each person's CURP, as Y-m-d, and the whole days left to it in the company's time zone
 * (0 from that day on).
 */
final readonly class CurpDue
{
    public function __construct(public string $day, public int $daysLeft) {}
}
