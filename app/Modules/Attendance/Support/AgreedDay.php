<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\AttendanceSchedule;
use Carbon\CarbonInterface;

/**
 * What a schedule agrees for one day (criterio 2.6): its minutes, its start time and its lunch apart from them with how much of
 * it counts as worked, as the day of the person (PunchWorkerDay) and their next days (UpcomingDays) give it.
 */
final class AgreedDay
{
    /** @return array{start: string|null, minutes: int, lunchMinutes: int|null, lunchCountedMinutes: int|null, lunchRule: string|null}|null null with no schedule or none of the day */
    public static function of(?AttendanceSchedule $schedule, CarbonInterface $date): ?array
    {
        $minutes = $schedule?->minutes_by_weekday[$date->isoWeekday()] ?? 0;

        if ($schedule === null || $minutes === 0) {
            return null;
        }

        $start = $schedule->starts_by_weekday[$date->isoWeekday()] ?? null;

        return [
            'start' => $start === null ? null : sprintf('%02d:%02d', intdiv($start, 60), $start % 60),
            'minutes' => $minutes,
            'lunchMinutes' => $schedule->lunch_minutes,
            // The rule and the minutes come together or not at all (the database checks it).
            'lunchCountedMinutes' => $schedule->lunch_rule?->countedMinutes($schedule->lunch_minutes ?? 0),
            'lunchRule' => $schedule->lunch_rule?->value,
        ];
    }
}
