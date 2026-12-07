<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\WeekSummary;
use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Organization\Contracts\Roster;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The days with overtime that RH can authorize (criterio 2.10), with their minutes: the single source of those minutes, so
 * the queue, a decision, the person's pages, «Mi semana» and the report say the same. Each week is counted whole, as
 * criterio 2.9 counts it (HoursCalculator: an open day's minutes still count toward the weekly maximum); only then are the
 * days still open or left with no end taken out, which have no overtime to decide. A rest day worked is not overtime.
 */
final class OvertimeWeeks
{
    /**
     * Of one week counted whole, the overtime minutes of each day that can be decided: a day whose last stretch has no end,
     * still open or forgotten (criterio 5.2), is left out. A closed day counts at once; if another stretch joins it later,
     * its minutes change and it goes back to pending (OvertimeStates).
     *
     * @param  array<string, list<AttendanceMark>>  $marksByDay  the week's marks by local date (EffectiveMarks)
     * @return array<string, int> by date (Y-m-d), only the days that have any
     */
    public static function fromSummary(WeekSummary $summary, array $marksByDay): array
    {
        return array_filter($summary->overtimeByDay, fn (string $date): bool => ! WorkedDay::missingEnd($marksByDay[$date] ?? []), ARRAY_FILTER_USE_KEY);
    }

    /**
     * The minutes of each person's days with overtime in the whole weeks from the one of `$from` to the one of `$to` (their
     * dates only): the dates are local, each day kept by its start's own zone (EffectiveMarks). In a fixed number of queries,
     * however many people or weeks.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, array<string, int>> by employee id (every one of the company asked for, in the order asked), then by date
     */
    public static function of(array $employeeIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $people = resolve(Roster::class)->findMany($employeeIds);

        if ($people === []) {
            return [];
        }

        $ids = array_keys($people);
        $first = CarbonImmutable::parse($from->toDateString())->startOfWeek(CarbonInterface::MONDAY);
        $last = CarbonImmutable::parse($to->toDateString())->endOfWeek(CarbonInterface::SUNDAY);
        $schedules = ScheduleTimeline::of($ids);
        $marks = EffectiveMarks::byDayBetween($ids, $first, $last, $schedules);
        $minutes = [];

        foreach (array_keys(array_intersect_key(array_flip($employeeIds), $people)) as $id) {
            $minutes[$id] = [];

            for ($monday = $first; $monday <= $last; $monday = $monday->addWeek()) {
                $minutes[$id] += self::week($id, $monday, $marks[$id] ?? [], $schedules);
            }
        }

        return $minutes;
    }

    /**
     * @param  array<string, list<AttendanceMark>>  $byDay
     * @return array<string, int>
     */
    private static function week(string $employeeId, CarbonImmutable $monday, array $byDay, ScheduleTimeline $schedules): array
    {
        $hours = [];

        foreach (range(0, 6) as $offset) {
            $date = $monday->addDays($offset);
            $hours[] = WorkedDay::hours($date, $byDay[$date->toDateString()] ?? [], $schedules->on($employeeId, $date));
        }

        $sunday = $monday->addDays(6);
        $summary = HoursCalculator::week($hours, $schedules->on($employeeId, $sunday)->shift_type ?? ShiftType::Day, LegalLimits::yearOfWeek($monday));

        return self::fromSummary($summary, $byDay);
    }
}
