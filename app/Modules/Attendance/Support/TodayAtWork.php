<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Leave\Contracts\Absences;
use App\Modules\Tenancy\Contracts\Timezones;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * «Hoy» of RH's overview and of Humi, each center read in its own zone (criterios 2.6 and 5.2), counts only. Expected are
 * the people whose schedule has a working day today with a start time and who are not away with vacations or a leave;
 * of them, who already started (and, as the report reads lateness, who started past the tolerance of their base center, a
 * visit at the visited center's clock), and who has not though
 * their start time and that tolerance passed (the tolerance exact is not late, criterio 4.1). The tolerance said is the
 * one the centers in view share, null when they differ. Whoever works today with no start time,
 * by their schedule or held to 8 h a day and Sunday to rest without one (criterio 2.9), is counted apart: nobody can tell
 * they are late. A night shift is waited for from its own start, today's. Yesterday's days with no end are the ones whose
 * end was forgotten (criterio 5.2): followed by a start today, or open `attendance.punch.forgotten_end_hours`; a night
 * still going is not one. Six queries whatever the number of people or centers (seven when the company lets its centers
 * change their rules), none for nobody.
 */
final readonly class TodayAtWork
{
    public function __construct(private Timezones $timezones, private Absences $absences) {}

    /**
     * @param  array<string, list<string>>  $byCenter  the ids of the active people of each center in view, by center id
     * @return array{expected: int, arrived: int, notArrived: int, late: int, withoutStart: int, openYesterday: int, tolerance: int|null}
     */
    public function of(array $byCenter): array
    {
        $counts = ['expected' => 0, 'arrived' => 0, 'notArrived' => 0, 'late' => 0, 'withoutStart' => 0, 'openYesterday' => 0, 'tolerance' => 0];
        $people = array_merge([], ...array_values($byCenter));
        $now = CarbonImmutable::now();
        $todays = array_map(fn (string $zone): CarbonImmutable => $now->setTimezone($zone)->startOfDay(), $this->timezones->forCenters(array_keys($byCenter)));

        if ($people === [] || $todays === []) {
            return $counts;
        }

        $schedules = ScheduleTimeline::of($people);
        $marks = EffectiveMarks::byDayBetween($people, min($todays)->subDay(), max($todays), $schedules);
        $away = $this->away($people, min($todays), max($todays));
        $rules = CenterPolicy::forMany(array_keys($byCenter));
        $tolerances = array_unique(array_map(fn (AttendancePolicy $policy): int => $policy->late_tolerance_minutes, $rules));
        $counts['tolerance'] = count($tolerances) === 1 ? reset($tolerances) : null;
        // A start on a visit is measured at the visited center's clock (criterio 2.6); a center in view costs no query more.
        $visitZones = WorkedDay::visitZones(array_merge([], ...array_merge([], ...array_map(array_values(...), array_values($marks)))));

        foreach ($byCenter as $centerId => $ids) {
            $today = $todays[$centerId] ?? throw new LogicException("Center [{$centerId}] has no zone.");
            // The keys are the people's base centers: their tolerance, also on a visit (criterio 4.1).
            $tolerance = $rules[$centerId]->late_tolerance_minutes;

            foreach ($ids as $id) {
                $counts['openYesterday'] += self::forgotten($marks[$id][$today->subDay()->toDateString()] ?? [], $marks[$id][$today->toDateString()] ?? [], $now) ? 1 : 0;
                $counts = isset($away[$id][$today->toDateString()]) ? $counts : self::expect($counts, $today, $now, $schedules->on($id, $today), $marks[$id][$today->toDateString()] ?? [], $visitZones, $tolerance);
            }
        }

        return $counts;
    }

    /**
     * How many people of these centers marked today, in their own center's zone, on a visit at a center enabled for them
     * (criterio 4.2). A count, never whom; one query, none for nobody.
     *
     * @param  array<string, list<string>>  $byCenter  the ids of the active people of each center in view, by center id
     */
    public function visiting(array $byCenter): int
    {
        $todays = array_map(fn (string $zone): CarbonImmutable => CarbonImmutable::now()->setTimezone($zone)->startOfDay(), $this->timezones->forCenters(array_keys($byCenter)));

        if (array_merge([], ...array_values($byCenter)) === [] || $todays === []) {
            return 0;
        }

        $visitors = [];
        $marks = AttendanceMark::query()->whereIn('work_center_id', array_keys($byCenter))->whereNotNull('visit_center_id')
            ->where('marked_at', '>=', min($todays)->utc())->get(['employee_id', 'work_center_id', 'marked_at']);

        foreach ($marks as $mark) {
            $active = in_array($mark->employee_id, $byCenter[$mark->work_center_id] ?? [], true);
            $today = $todays[$mark->work_center_id] ?? null;

            if ($active && $today !== null && $mark->marked_at?->greaterThanOrEqualTo($today) === true) {
                $visitors[$mark->employee_id] = true;
            }
        }

        return count($visitors);
    }

    /**
     * Where one person of today adds to the counts: nothing on a rest day.
     *
     * @param  array{expected: int, arrived: int, notArrived: int, late: int, withoutStart: int, openYesterday: int, tolerance: int|null}  $counts
     * @param  list<AttendanceMark>  $marks  today's
     * @param  array<string, string>  $visitZones  the zones of the centers visited, by id
     * @param  int  $tolerance  of the person's base center
     * @return array{expected: int, arrived: int, notArrived: int, late: int, withoutStart: int, openYesterday: int, tolerance: int|null}
     */
    private static function expect(array $counts, CarbonImmutable $today, CarbonImmutable $now, ?AttendanceSchedule $schedule, array $marks, array $visitZones, int $tolerance): array
    {
        $day = WorkedDay::hours($today, $marks, $schedule, $tolerance, false, $visitZones);
        $start = $schedule?->starts_by_weekday[$today->isoWeekday()] ?? null;

        if ($day->restDay) {
            return $counts;
        }

        if ($start === null) {
            return [...$counts, 'withoutStart' => $counts['withoutStart'] + 1];
        }

        $arrived = array_any($marks, fn (AttendanceMark $mark): bool => $mark->type === MarkType::Start);
        // As lateness is read (WorkedDay): whole minutes past the start, late beyond the tolerance. With no mark yet nobody knows
        // where they will go: waited for at their own center's clock (criterio 2.6).
        $due = intdiv($now->getTimestamp() - $today->setTime(intdiv($start, 60), $start % 60)->getTimestamp(), 60) > $tolerance;

        return [
            ...$counts,
            'expected' => $counts['expected'] + 1,
            'arrived' => $counts['arrived'] + ($arrived ? 1 : 0),
            'late' => $counts['late'] + (($day->lateMinutes ?? 0) > 0 ? 1 : 0),
            'notArrived' => $counts['notArrived'] + (! $arrived && $due ? 1 : 0),
        ];
    }

    /**
     * Yesterday's day lost its end: it has none, and a start followed it today or it was opened that long ago.
     *
     * @param  list<AttendanceMark>  $yesterday
     * @param  list<AttendanceMark>  $today
     */
    private static function forgotten(array $yesterday, array $today, CarbonImmutable $now): bool
    {
        $opened = array_find(array_reverse($yesterday), fn (AttendanceMark $mark): bool => $mark->type === MarkType::Start)?->marked_at;

        return WorkedDay::missingEnd($yesterday) && ($today !== [] || ($opened !== null
            && $now->getTimestamp() - $opened->getTimestamp() >= config()->integer('attendance.punch.forgotten_end_hours') * 3600));
    }

    /**
     * The local dates each person is away with approved vacations or a leave, between two dates. One query.
     *
     * @param  list<string>  $people
     * @return array<string, array<string, true>>
     */
    private function away(array $people, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $away = [];

        // By their dates only: the absence's are calendar dates, the days asked are local midnights.
        foreach ($this->absences->between($from, $to, $people) as $absence) {
            $last = min($absence->to->toDateString(), $to->toDateString());

            for ($date = CarbonImmutable::parse(max($absence->from->toDateString(), $from->toDateString())); $date->toDateString() <= $last; $date = $date->addDay()) {
                $away[$absence->employeeId][$date->toDateString()] = true;
            }
        }

        return $away;
    }
}
