<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Data;

/** A center's screen paired with the tablet, allowed to take marks with a badge: which screen, and of which center. */
final readonly class PairedScreen
{
    public function __construct(public string $kioskId, public string $workCenterId) {}
}
