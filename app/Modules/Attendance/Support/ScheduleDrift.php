<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Tenancy\Contracts\Timezones;
use Carbon\CarbonImmutable;

/**
 * Whose agreed schedule no longer says how they work (board Horarios, «Desfasados»): over the last 4 whole weeks, in the
 * company's zone, the days their schedule in effect set as working days and they marked complete (with marks and an end),
 * when there are at least 5 of them, and the average of what they worked a day is more than 30 minutes away from what the
 * schedule set for those days, over or under. A day off, a rest day, a day still open and whoever has no schedule (8 h is
 * not an agreement) are not measured. The averages, in whole minutes: what the schedule set, what was worked and the
 * difference. Read in three queries whatever the number of people (two with their schedules already read).
 */
final readonly class ScheduleDrift
{
    public const int WEEKS = 4;

    public const int MIN_DAYS = 5;

    public const int TOLERANCE_MINUTES = 30;

    public function __construct(private Timezones $timezones) {}

    /**
     * @param  list<string>  $employeeIds
     * @param  ScheduleTimeline|null  $schedules  theirs, when the caller already read them
     * @return array<string, array{days: int, planned: int, worked: int, difference: int}> the people drifted, by id
     */
    public function of(array $employeeIds, ?ScheduleTimeline $schedules = null): array
    {
        if ($employeeIds === []) {
            return [];
        }

        // ponytail: hydrates 4 weeks of marks of every person in view (one query, each inside its index-bounded window), as
        // TeamWeek does for one: fine for hundreds; past a few thousand, keep the daily minutes in a table when days close.
        $thisWeek = WeekPeriod::containing(CarbonImmutable::now(), $this->timezones->forTenant())->start();
        $first = $thisWeek->subWeeks(self::WEEKS);
        $schedules ??= ScheduleTimeline::of($employeeIds);
        $marks = EffectiveMarks::byDayBetween($employeeIds, $first, $thisWeek->subDay(), $schedules);
        $drifted = [];

        foreach ($employeeIds as $employeeId) {
            $drift = self::measure($employeeId, $first, $marks[$employeeId] ?? [], $schedules);

            if ($drift !== null) {
                $drifted[$employeeId] = $drift;
            }
        }

        return $drifted;
    }

    /**
     * @param  array<string, list<AttendanceMark>>  $byDay
     * @return array{days: int, planned: int, worked: int, difference: int}|null
     */
    private static function measure(string $employeeId, CarbonImmutable $first, array $byDay, ScheduleTimeline $schedules): ?array
    {
        [$days, $planned, $worked] = [0, 0, 0];

        foreach (range(0, self::WEEKS * 7 - 1) as $offset) {
            $date = $first->addDays($offset);
            $schedule = $schedules->on($employeeId, $date);
            $marks = $byDay[$date->toDateString()] ?? [];
            $hours = $schedule === null || $marks === [] || WorkedDay::missingEnd($marks) ? null : WorkedDay::hours($date, $marks, $schedule);

            if ($hours !== null && ! $hours->restDay) {
                $days++;
                $planned += $hours->scheduledMinutes;
                $worked += $hours->workedMinutes;
            }
        }

        if ($days < self::MIN_DAYS || abs($worked - $planned) <= self::TOLERANCE_MINUTES * $days) {
            return null;
        }

        return ['days' => $days, 'planned' => intdiv($planned, $days), 'worked' => intdiv($worked, $days), 'difference' => intdiv($worked - $planned, $days)];
    }
}
