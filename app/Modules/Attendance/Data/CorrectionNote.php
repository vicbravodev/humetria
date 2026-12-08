<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Data;

/**
 * One thing a correction changed in a day (criterio 5.3): the line the CSV and the printed report say, and its parts for the
 * screen to group by who asked and why: what changed, whether the person asked for it, and the reason given.
 */
final readonly class CorrectionNote
{
    public function __construct(
        public string $text,
        public string $change,
        public bool $requested,
        public string $reason,
    ) {}
}
