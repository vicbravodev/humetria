<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Data;

/**
 * What became of the days with overtime RH decided at once (criterio 2.10): those decided, those left because they are one's
 * own (OwnRecord) and those that changed since RH read them (other minutes, no overtime left, or their base center does not
 * ask it): those are read again.
 */
final readonly class OvertimeOutcome
{
    public function __construct(public int $decided, public int $own, public int $changed) {}
}
