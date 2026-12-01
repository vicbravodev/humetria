<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use Carbon\CarbonImmutable;

/**
 * The weeks a change of a mark touches, by their Monday ('Y-m-d'): those of the mark's old time and its new one, each by the
 * day it belongs to (the start before it; a night that ends on Monday belongs to Sunday's week). What a confirmed week
 * reopens on (ReopenWeeks) and what RH is told before approving (CorrectionPreview).
 */
final class TouchedWeeks
{
    /**
     * @param  list<CarbonImmutable>  $instants  the time the mark had, if it had one, and the time it will have
     * @param  string  $timezone  the zone of the person's center, where their weeks are read
     * @return list<string>
     */
    public static function of(string $employeeId, array $instants, string $timezone): array
    {
        $weeks = [];
        // A start may belong to the shift of the day before or after its date (EffectiveMarks::dayOf): the weeks around it too.
        $window = config()->integer('attendance.shift_start_window_hours');

        foreach ($instants as $at) {
            $start = self::startBefore($employeeId, $at);

            foreach (array_filter([$at, $start]) as $instant) {
                $weeks[] = WeekPeriod::containing($instant->subHours($window), $timezone)->start()->toDateString();
                $weeks[] = WeekPeriod::containing($instant, $timezone)->start()->toDateString();
                $weeks[] = WeekPeriod::containing($instant->addHours($window), $timezone)->start()->toDateString();
            }
        }

        return array_values(array_unique($weeks));
    }

    /** The last start at or before a moment, replaced ones included: a wider guess only touches a week more. */
    private static function startBefore(string $employeeId, CarbonImmutable $at): ?CarbonImmutable
    {
        return AttendanceMark::query()->where('employee_id', $employeeId)->where('type', MarkType::Start)
            ->where('marked_at', '<=', $at->utc())->latest('marked_at')->first(['marked_at'])?->marked_at;
    }
}
