<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\DayHours;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\MarkReview;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Leave\Contracts\Absences;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * A person's last weeks, up to eight and up to the one in view, the newest first, from the week of their hire (an earlier one with
 * marks is kept): each split as criterio 2.9 splits it, its days for
 * the week ribbon (with the days away), the days left with no end (not the one still open now), the marks made without
 * a connection that wait for RH and the person's answer (`away` for a week they were away and worked nothing in, `no_marks`
 * for one that ended with none, with the days left uncovered when the company asks them: WeekCompleteness). And what
 * the person did on average each weekday of the last four (the first start and the last end of the days with both), to set
 * beside the agreed schedule. Read in a fixed number of queries whatever their marks: the marks in two, the last mark, the
 * reviews, the answers, the absences and, with Vacaciones y permisos, the holidays.
 */
final class PersonWeeks
{
    /** How many weeks the section shows: a payroll's fortnight and a month at a glance. */
    public const int WEEKS = 8; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** How many of them the average of the real schedule takes. */
    private const int AVERAGED = 4; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * @param  int|null  $internalCap  the hours of the internal weekly cap of the person's base center (criterio 2.3); null with none
     * @return array{weeks: list<array<string, mixed>>, viewed: string, since: string|null, real: list<array{start: int|null, end: int|null, days: int}>} `viewed` is the status of the week in view, `since` the hire date when it cut the list
     */
    public static function of(string $employeeId, WeekPeriod $last, ScheduleTimeline $schedules, ?CarbonImmutable $hiredOn, ?int $internalCap): array
    {
        $timezone = $last->timezone();
        $periods = array_map(fn (int $back): WeekPeriod => WeekPeriod::ofDate($last->start()->subWeeks($back), $timezone), range(0, self::WEEKS - 1));
        $first = $periods[self::WEEKS - 1];
        $byDay = EffectiveMarks::byDayBetween([$employeeId], $first->start(), $last->end(), $schedules)[$employeeId] ?? [];
        $marks = array_merge([], ...array_values($byDay));
        $latest = EffectiveMarks::latestIds([$employeeId])[$employeeId] ?? null;
        $offline = array_map(fn (AttendanceMark $mark): string => $mark->id, array_values(array_filter($marks, fn (AttendanceMark $mark): bool => in_array($mark->method, [MarkMethod::OfflineQr, MarkMethod::OfflineDeclared], true))));
        $reviews = MarkReview::latestByMark($offline);
        $answers = WeeklyConfirmation::query()->where('employee_id', $employeeId)
            ->whereBetween('week_start', [$first->start()->toDateString(), $last->start()->toDateString()])
            ->get(['week_start', 'status'])
            ->mapWithKeys(fn (WeeklyConfirmation $answer): array => [$answer->week_start->toDateString() => $answer->status->value])->all();
        $absences = resolve(Absences::class)->between($first->start(), $last->end(), [$employeeId]);
        // Without Vacaciones y permisos nobody can justify a day: none is counted as uncovered (criterio 5.2).
        $holidays = resolve(Companies::class)->current()->allows('vacations') ? resolve(Absences::class)->holidaysBetween($first->start(), $last->end()) : null;
        $weeks = [];
        $viewed = 'open';
        $cut = false;

        foreach ($periods as $back => $period) {
            $away = AbsentDays::of($absences, $period)[$employeeId] ?? [];
            $days = [];
            $hours = [];
            $missing = 0;

            foreach (range(0, 6) as $offset) {
                $date = $period->start()->addDays($offset);
                $dayMarks = $byDay[$date->toDateString()] ?? [];
                $hours[] = WorkedDay::hours($date, $dayMarks, $schedules->on($employeeId, $date), 0, isset($away[$offset]));
                $missing += WorkedDay::missingEnd($dayMarks) && ! WorkedDay::stillOpen($dayMarks, $date, $latest, $timezone) ? 1 : 0;
                $days[] = isset($away[$offset]);
            }

            $summary = HoursCalculator::week($hours, $schedules->on($employeeId, $period->end())->shift_type ?? ShiftType::Day, LegalLimits::yearOfWeek($period->start()));
            $start = $period->start()->toDateString();
            $weekMarks = array_merge([], ...array_map(fn (DayHours $day): array => $byDay[$day->date->toDateString()] ?? [], $hours));
            $status = $answers[$start] ?? self::unanswered($period, $days, $hours, $weekMarks !== []);
            $viewed = $back === 0 ? $status : $viewed;

            // Before the person was hired there is no week of theirs, unless it has marks.
            if ($hiredOn !== null && $period->end()->toDateString() < $hiredOn->toDateString() && $weekMarks === []) {
                $cut = true;

                continue;
            }

            $uncovered = $status === 'no_marks' && $holidays !== null
                ? count(WeekCompleteness::of($period, $byDay, $schedules, $employeeId, $away, $holidays, $hiredOn)->uncoveredDays())
                : 0;
            $weeks[] = [
                'start' => $start,
                'end' => $period->end()->toDateString(),
                'days' => array_map(fn (DayHours $day, bool $absent): array => [
                    'worked' => $day->workedMinutes,
                    'overtime' => $summary->overtimeByDay[$day->date->toDateString()] ?? 0,
                    'absent' => $absent,
                ], $hours, $days),
                'ordinaryMinutes' => $summary->ordinaryMinutes,
                'overtimeMinutes' => $summary->overtimeMinutes,
                'restDayMinutes' => $summary->restDayMinutes,
                'missingEnds' => $missing,
                'toVerify' => count(array_filter($weekMarks, fn (AttendanceMark $mark): bool => in_array($mark->id, $offline, true) && ! isset($reviews[$mark->id]))),
                'uncoveredDays' => $uncovered,
                'status' => $status,
                // The internal cap it went past, null under it: it only warns, never a legal limit.
                'overInternalCap' => TeamWeek::overInternalCap($summary, $internalCap),
            ];
        }

        return ['weeks' => $weeks, 'viewed' => $viewed, 'since' => $cut ? $hiredOn?->toDateString() : null, 'real' => self::real($byDay, array_slice($periods, 0, self::AVERAGED))];
    }

    /**
     * A week with no answer: open while in course; once over, `away` when the person was away and worked nothing in it (no
     * week opens without marks, so there is nothing to answer, #240), `no_marks` with none (it cannot be confirmed), else
     * waiting for their answer.
     *
     * @param  list<bool>  $away  each day, whether they were away
     * @param  list<DayHours>  $hours
     */
    private static function unanswered(WeekPeriod $period, array $away, array $hours, bool $marked): string
    {
        if (! $period->isOver()) {
            return 'open';
        }

        $worked = array_sum(array_map(fn (DayHours $day): int => $day->workedMinutes, $hours));

        if (in_array(true, $away, true) && $worked === 0) {
            return 'away';
        }

        return $marked ? WeekStatus::Pending->value : 'no_marks';
    }

    /**
     * Each weekday, Monday first: the average of the first start and of the last end, in minutes from the local midnight of
     * the day, of the days in these weeks that have both; nulls with none.
     *
     * @param  array<string, list<AttendanceMark>>  $byDay
     * @param  list<WeekPeriod>  $periods
     * @return list<array{start: int|null, end: int|null, days: int}>
     */
    private static function real(array $byDay, array $periods): array
    {
        return array_map(function (int $offset) use ($byDay, $periods): array {
            $starts = [];
            $ends = [];

            foreach ($periods as $period) {
                $date = $period->start()->addDays($offset);
                $marks = $byDay[$date->toDateString()] ?? [];
                $start = array_find($marks, fn (AttendanceMark $mark): bool => $mark->type === MarkType::Start);
                $end = array_find(array_reverse($marks), fn (AttendanceMark $mark): bool => $mark->type === MarkType::End);

                if ($start !== null && $end !== null) {
                    $starts[] = self::minutes($start, $date->toDateString());
                    $ends[] = self::minutes($end, $date->toDateString());
                }
            }

            return [
                'start' => $starts === [] ? null : (int) round(array_sum($starts) / count($starts)),
                'end' => $ends === [] ? null : (int) round(array_sum($ends) / count($ends)),
                'days' => count($starts),
            ];
        }, range(0, 6));
    }

    /** Minutes from the local midnight of the day: past 1440 when the mark fell on the next day. */
    private static function minutes(AttendanceMark $mark, string $date): int
    {
        $at = ($mark->marked_at ?? throw new LogicException("Mark [{$mark->id}] has no time."))->setTimezone($mark->timezone);

        return intdiv($at->getTimestamp() - CarbonImmutable::parse($date, $mark->timezone)->getTimestamp(), 60);
    }
}
