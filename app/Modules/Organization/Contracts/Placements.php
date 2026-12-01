<?php

declare(strict_types=1);

namespace App\Modules\Organization\Contracts;

use Carbon\CarbonImmutable;

/** Where the people of the current company worked on a past day. */
interface Placements
{
    /**
     * The work center the person had on that date (its date only): the one they have now, unless a change kept in the audit trail
     * came after it. A change counts from the day it took effect, and never later than the day it was recorded. Null for someone
     * who is not of the company, or had none.
     */
    public function centerOn(string $employeeId, CarbonImmutable $date): ?string;
}
