<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\DayHours;
use App\Modules\Attendance\Data\WeekSummary;
use App\Modules\Attendance\Enums\OverLimit;
use App\Modules\Attendance\Enums\ShiftType;

/**
 * The weeks of many people for RH's panel: each split as criterio 2.9 says, read in two queries whatever their number
 * (their marks and their schedules), and whether each is near the year's limits.
 */
final class TeamWeek
{
    /** A week is at risk from this share of the year's weekly overtime cap (art. 66), before it is exceeded. */
    private const int RISK_PERCENT = 80; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * @param  list<string>  $employeeIds
     * @return array<string, WeekSummary> by employee id, in the order asked
     */
    public static function summaries(array $employeeIds, WeekPeriod $week): array
    {
        return self::withDays($employeeIds, $week)[0];
    }

    /**
     * The same summaries and, for each person, the minutes worked each day of the week (seven, Monday to Sunday: what the
     * week ribbon draws).
     *
     * @param  list<string>  $employeeIds
     * @return array{0: array<string, WeekSummary>, 1: array<string, list<int>>} both by employee id, in the order asked
     */
    public static function withDays(array $employeeIds, WeekPeriod $week): array
    {
        if ($employeeIds === []) {
            return [[], []];
        }

        // ponytail: hydrates every scoped person's marks of the week (one query, each inside its index-bounded window): fine
        // for hundreds of people; past a few thousand, aggregate the minutes in SQL or chunk the ids.
        $schedules = ScheduleTimeline::of($employeeIds);
        $byPerson = EffectiveMarks::byDayOf($employeeIds, $week, $schedules);
        $summaries = [];
        $worked = [];

        foreach ($employeeIds as $employeeId) {
            $days = array_map(
                fn (int $offset) => WorkedDay::hours($date = $week->start()->addDays($offset), $byPerson[$employeeId][$date->toDateString()] ?? [], $schedules->on($employeeId, $date)),
                range(0, 6),
            );
            $summaries[$employeeId] = HoursCalculator::week($days, $schedules->on($employeeId, $week->end())->shift_type ?? ShiftType::Day, LegalLimits::yearOfWeek($week->start()));
            $worked[$employeeId] = array_map(fn (DayHours $day): int => $day->workedMinutes, $days);
        }

        return [$summaries, $worked];
    }

    /**
     * A week that broke a limit of arts. 66 or 68, or whose overtime reached 80 % of the year's weekly cap: RH still has
     * days to spread the work before it goes over.
     */
    public static function atRisk(WeekSummary $summary, int $year): bool
    {
        return $summary->flags !== [] || $summary->overtimeMinutes * 100 >= LegalLimits::weeklyOvertimeCapMinutes($year) * self::RISK_PERCENT;
    }

    /**
     * The hours of the internal weekly cap (criterio 2.3) a week went past: only once its overtime is more than them (6:00
     * with a cap of 6 is not, 6:01 is); null under it or with no cap. It only warns: no legal flag nor pay changes.
     */
    public static function overInternalCap(WeekSummary $summary, ?int $capHours): ?int
    {
        return $capHours !== null && $summary->overtimeMinutes > $capHours * 60 ? $capHours : null;
    }

    /**
     * Of each week, the internal cap of the person's base center it went past, read today also of a past week, as BaseRules
     * reads it: its queries, however many people.
     *
     * @param  array<string, WeekSummary>  $summaries  by employee id
     * @param  array<string, string>  $bases  the base center of each person, by employee id
     * @return array<string, int|null> by employee id, of the weeks given
     */
    public static function overInternalCaps(array $summaries, array $bases): array
    {
        $rules = BaseRules::of(array_intersect_key($bases, $summaries));
        $over = [];

        foreach ($summaries as $employeeId => $summary) {
            $over[$employeeId] = self::overInternalCap($summary, isset($rules[$employeeId]) ? $rules[$employeeId]->internal_overtime_cap_hours : null);
        }

        return $over;
    }

    /**
     * Where a week stands against the year's weekly cap of overtime (criterio 2.3): `over` once it went past it, `near` from
     * 80 % of it, null below.
     */
    private static function cap(WeekSummary $summary, int $year): ?string
    {
        return match (true) {
            in_array(OverLimit::WeeklyOvertimeOverCap, $summary->flags, true) => 'over',
            $summary->overtimeMinutes * 100 >= LegalLimits::weeklyOvertimeCapMinutes($year) * self::RISK_PERCENT => 'near',
            default => null,
        };
    }

    /**
     * How many of these weeks are near the cap and how many went over it.
     *
     * @param  array<string, WeekSummary>  $summaries
     * @return array{near: int, over: int}
     */
    public static function capCounts(array $summaries, int $year): array
    {
        $caps = array_map(fn (WeekSummary $summary): ?string => self::cap($summary, $year), $summaries);

        return ['near' => count(array_keys($caps, 'near', true)), 'over' => count(array_keys($caps, 'over', true))];
    }
}
