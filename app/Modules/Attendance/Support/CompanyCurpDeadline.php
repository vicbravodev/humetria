<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Contracts\CurpDeadline;
use App\Modules\Attendance\Data\CurpDue;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Carbon\CarbonImmutable;

/**
 * The company's size is its active people in the centers in use, as the puesta en marcha counts them.
 */
final readonly class CompanyCurpDeadline implements CurpDeadline
{
    public function __construct(private WorkCenters $workCenters, private Roster $roster, private Timezones $timezones) {}

    public function current(): ?CurpDue
    {
        $day = ImplementationCalendar::dueFor(count(PanelScope::of($this->workCenters, $this->roster, null)->people));
        // Read whatever the size, so a page asks the same queries for ten people as for eleven.
        $zone = $this->timezones->forTenant();

        if ($day === null) {
            return null;
        }

        return new CurpDue($day, max(0, (int) CarbonImmutable::now($zone)->startOfDay()->diffInDays(CarbonImmutable::parse($day, $zone))));
    }
}
