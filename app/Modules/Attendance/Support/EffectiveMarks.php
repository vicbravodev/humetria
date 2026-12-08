<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The marks that count (criterio 5.4 and the design's Correcciones): a correction replaces its original, and one with no
 * time voids it. A day belongs to the local date of its start in the zone the start was taken (each mark keeps its own),
 * even when it ends after midnight: a center that changes zone never moves an old day.
 */
final class EffectiveMarks
{
    /**
     * The person's marks no correction replaced.
     *
     * @return Builder<AttendanceMark>
     */
    public static function of(string $employeeId): Builder
    {
        return self::query()->where('employee_id', $employeeId);
    }

    /**
     * The marks of the company no correction replaced, of everyone.
     *
     * @return Builder<AttendanceMark>
     */
    public static function query(): Builder
    {
        return AttendanceMark::query()
            ->whereNotNull('marked_at')
            ->whereNotExists(fn (QueryBuilder $query) => $query->from('attendance_marks', 'corrections')->whereColumn('corrections.corrects_mark_id', 'attendance_marks.id'));
    }

    /**
     * The id of the last mark of each person made in the last days, by employee id; a person with none is left out. One query.
     * The bound keeps it from reading years of marks: it is asked to know whether a day of yesterday or today is still going.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, string>
     */
    public static function latestIds(array $employeeIds): array
    {
        $latest = [];

        if ($employeeIds === []) {
            return $latest;
        }

        foreach (self::query()->select(['id', 'employee_id'])->distinct(['employee_id'])->among('employee_id', $employeeIds)
            ->where('marked_at', '>=', CarbonImmutable::now('UTC')->subDays(4)->format('Y-m-d H:i:s.uP'))
            ->orderBy('employee_id')->orderByDesc('marked_at')->get() as $mark) {
            $latest[$mark->employee_id] = $mark->id;
        }

        return $latest;
    }

    /**
     * The marks of the days that start in the week, in order of time.
     *
     * @return list<AttendanceMark>
     */
    public static function forWeek(string $employeeId, WeekPeriod $week, ?ScheduleTimeline $schedules = null): array
    {
        return array_merge([], ...array_values(self::byDay($employeeId, $week, $schedules)));
    }

    /**
     * The same marks by the local date of their day ('Y-m-d').
     *
     * @return array<string, list<AttendanceMark>>
     */
    public static function byDay(string $employeeId, WeekPeriod $week, ?ScheduleTimeline $schedules = null): array
    {
        return self::byDayOf([$employeeId], $week, $schedules)[$employeeId];
    }

    /**
     * The days of several people at once, in two queries whatever their number, each person read from their own window:
     * from their last start before the week (its marks in the week are that day's, not the week's) to their first start
     * after it (whatever comes before is the end of the week's last day, however late). The windows come first, each bound
     * found by one step on the (tenant_id, employee_id, marked_at) index; then only the marks inside them are read.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, array<string, list<AttendanceMark>>> by employee id, every one asked for
     */
    public static function byDayOf(array $employeeIds, WeekPeriod $week, ?ScheduleTimeline $schedules = null): array
    {
        return self::byDayBetween($employeeIds, $week->start(), $week->end(), $schedules);
    }

    /**
     * The same for any run of local dates, `$first` to `$last` both included (their dates only): a report's period, read
     * as byDayOf() reads a week, in two queries whatever its length or the number of people. The marks are read a day
     * wider on each side, whatever the zone, and each day is kept by the date of its start in that start's own zone, or by
     * the shift it starts (dayOf()) when the people's schedules come: every caller that shows or counts hours passes them.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, array<string, list<AttendanceMark>>> by employee id, every one asked for
     */
    public static function byDayBetween(array $employeeIds, CarbonImmutable $first, CarbonImmutable $last, ?ScheduleTimeline $schedules = null): array
    {
        return self::withReturns($employeeIds, $first, $last, $schedules)[0];
    }

    /**
     * byDayBetween(), and which of those days' starts return to work after a day closed with its end (criterio 5.2,
     * ReturnToWork::among), by mark id. Told over every mark read, so a start whose closed day falls before `$first` is told
     * too: each window begins at the last start before the period. No query more.
     *
     * @param  list<string>  $employeeIds
     * @return array{array<string, array<string, list<AttendanceMark>>>, array<string, true>}
     */
    public static function withReturns(array $employeeIds, CarbonImmutable $first, CarbonImmutable $last, ?ScheduleTimeline $schedules = null): array
    {
        if ($employeeIds === []) {
            return [[], []];
        }

        // A day on each side covers any zone of the world; the dates of each mark's own zone decide what stays.
        $start = CarbonImmutable::parse($first->toDateString(), 'UTC')->subDay();
        $next = CarbonImmutable::parse($last->toDateString(), 'UTC')->addDays(2);
        $windows = self::windows($employeeIds, $start, $next);
        $marks = AttendanceMark::query()
            ->select('attendance_marks.*')
            ->joinSub(
                DB::query()->fromRaw('unnest(?::uuid[], ?::timestamptz[], ?::timestamptz[]) as windows(employee_id, since, until)', [
                    self::pgArray(array_keys($windows)),
                    self::pgArray(array_column($windows, 0)),
                    self::pgArray(array_column($windows, 1)),
                ]),
                'windows',
                fn (JoinClause $join) => $join->on('windows.employee_id', '=', 'attendance_marks.employee_id')
                    ->on('attendance_marks.marked_at', '>=', 'windows.since')
                    ->on('attendance_marks.marked_at', '<', 'windows.until'),
            )
            ->whereNotExists(fn (QueryBuilder $query) => $query->from('attendance_marks', 'corrections')
                ->whereColumn('corrections.tenant_id', 'attendance_marks.tenant_id')
                ->whereColumn('corrections.corrects_mark_id', 'attendance_marks.id'))
            ->orderBy('attendance_marks.employee_id')
            ->orderBy('attendance_marks.marked_at')
            ->get()
            ->groupBy('employee_id');

        [$days, $returns] = [[], []];
        foreach ($employeeIds as $employeeId) {
            $read = array_values($marks->get($employeeId)?->all() ?? []);
            $days[$employeeId] = self::group($read, $first->toDateString(), $last->toDateString(), $schedules);
            $returning = ReturnToWork::among($read, $schedules);

            foreach (array_merge([], ...array_values($days[$employeeId])) as $mark) {
                if (isset($returning[$mark->id])) {
                    $returns[$mark->id] = true;
                }
            }
        }

        return [$days, $returns];
    }

    /**
     * Each person's window in UTC, by employee id: from their last effective start before the period (or the period's start)
     * to their first effective start after it (or 'infinity'). A start a correction replaced or voided does not count; the
     * correction does, as any start. Only this module's table is read: a person of another company has no start here and
     * gets the week's start to 'infinity', and the marks' own company bound gives them none.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, array{string, string}>
     */
    private static function windows(array $employeeIds, CarbonImmutable $periodStart, CarbonImmutable $nextStart): array
    {
        $tenant = resolve(CurrentTenant::class)->id();
        $start = self::utc($periodStart);
        $next = self::utc($nextStart);
        $rows = DB::select(
            'select people.id,
                (select starts.marked_at from "attendance_marks" as starts where starts.tenant_id = ? and starts.employee_id = people.id
                    and starts.type = ? and starts.marked_at < ?
                    and not exists (select 1 from "attendance_marks" as corrections where corrections.tenant_id = ? and corrections.corrects_mark_id = starts.id)
                    order by starts.marked_at desc limit 1) as since,
                (select starts.marked_at from "attendance_marks" as starts where starts.tenant_id = ? and starts.employee_id = people.id
                    and starts.type = ? and starts.marked_at >= ?
                    and not exists (select 1 from "attendance_marks" as corrections where corrections.tenant_id = ? and corrections.corrects_mark_id = starts.id)
                    order by starts.marked_at limit 1) as until
            from unnest(?::uuid[]) as people(id)',
            [
                $tenant, MarkType::Start->value, $start, $tenant,
                $tenant, MarkType::Start->value, $next, $tenant,
                self::pgArray(array_values(array_filter($employeeIds, Str::isUuid(...)))),
            ],
        );

        $windows = [];
        foreach ($rows as $row) {
            if (is_object($row) && property_exists($row, 'id') && is_string($row->id)) {
                $windows[$row->id] = [
                    property_exists($row, 'since') && is_string($row->since) ? $row->since : $start,
                    property_exists($row, 'until') && is_string($row->until) ? $row->until : 'infinity',
                ];
            }
        }

        return $windows;
    }

    private static function utc(CarbonImmutable $instant): string
    {
        return $instant->utc()->format('Y-m-d H:i:s.uP');
    }

    /**
     * A Postgres array literal of `$values`, each quoted.
     *
     * @param  array<array-key, string>  $values
     */
    private static function pgArray(array $values): string
    {
        return '{'.implode(',', array_map(fn (string $value): string => '"'.$value.'"', $values)).'}';
    }

    /**
     * One person's marks, in order of time, by the local date of their day.
     *
     * @param  list<AttendanceMark>  $marks
     * @return array<string, list<AttendanceMark>>
     */
    public static function days(array $marks, ?ScheduleTimeline $schedules): array
    {
        return self::group($marks, '0000-00-00', '9999-99-99', $schedules);
    }

    /**
     * @param  list<AttendanceMark>  $marks  one person's, in order of time
     * @param  string  $first  the period's first local date, Y-m-d
     * @param  string  $last  its last, Y-m-d
     * @return array<string, list<AttendanceMark>>
     */
    private static function group(array $marks, string $first, string $last, ?ScheduleTimeline $schedules): array
    {
        $days = [];
        $openDay = null;
        foreach ($marks as $mark) {
            // of() leaves the voids out; one here is a query that forgot it.
            $at = $mark->marked_at ?? throw new LogicException("Mark [{$mark->id}] has no time.");
            $day = $mark->type === MarkType::Start || $openDay === null ? self::dayOf($mark, $at, $schedules) : $openDay;
            $openDay = $mark->type === MarkType::End ? null : $day;

            if ($day >= $first && $day <= $last) {
                $days[$day][] = $mark;
            }
        }

        return $days;
    }

    /**
     * The day a mark that opens one belongs to: the local date, the day before or the day after whose shift starts nearest
     * it, within `attendance.shift_start_window_hours` (criterio 2.6, a night shift entered after midnight); its own local
     * date when no shift starts that near, or with no schedules. The start time is wall time of the person's center, read in
     * the zone the mark was taken, as the lateness reads it (WorkedDay).
     */
    private static function dayOf(AttendanceMark $mark, CarbonImmutable $at, ?ScheduleTimeline $schedules): string
    {
        $local = $at->setTimezone($mark->timezone);
        $window = config()->integer('attendance.shift_start_window_hours') * 3600;
        [$day, $nearest] = [null, PHP_INT_MAX];

        // Its own date first: a neighbour wins only when strictly nearer.
        foreach ([$local->toDateString(), $local->subDay()->toDateString(), $local->addDay()->toDateString()] as $date) {
            $weekday = CarbonImmutable::parse($date)->isoWeekday();
            $schedule = $schedules?->on($mark->employee_id, CarbonImmutable::parse($date));
            $start = ($schedule?->minutes_by_weekday[$weekday] ?? 0) > 0 ? $schedule?->starts_by_weekday[$weekday] ?? null : null;

            if ($start === null) {
                continue;
            }

            $distance = abs($at->getTimestamp() - CarbonImmutable::parse($date, $mark->timezone)->setTime(intdiv($start, 60), $start % 60)->getTimestamp());

            if ($distance <= $window && $distance < $nearest) {
                [$day, $nearest] = [$date, $distance];
            }
        }

        return $day ?? $local->toDateString();
    }
}
