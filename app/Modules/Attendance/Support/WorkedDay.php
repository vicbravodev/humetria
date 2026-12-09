<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\DayHours;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Tenancy\Contracts\Timezones;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * One day of a person from its marks (EffectiveMarks::byDay): the minutes worked net of the breaks, only between marks
 * (a stretch still open counts nothing, nobody closes it for the person), plus the part of the breaks the lunch rule of the
 * schedule counts as worked (criterio 2.6, «Comida»: the half hour of a continuous day, art. 63 and 2a./J. 84/2007; all of
 * them when the person cannot leave, art. 64; none in a discontinuous day, nor with no rule), against the minutes their
 * schedule set for its weekday. A weekday the schedule leaves at 0 is a rest day. A person with no schedule yet is held to the legal daily
 * maximum of a day shift (art. 61) and rests on Sunday (art. 69): a Sunday they work is a rest day worked (art. 73).
 *
 * The lateness is informational (criterios 2.6): the minutes between the schedule's start time for the weekday and the day's
 * first start mark, once the company's tolerance (inclusive) has passed; 0 within it, null with no start time, no start
 * mark, a rest day or an approved absence. It never changes the minutes worked or scheduled. The start time is wall
 * time of the person's center, read in the zone the start was taken (a center that later changes zone keeps its old
 * days right); a start taken at another center (a trip, «fuera de su centro») is not measured against the shift: null.
 * A start on a visit to a center enabled for the person is read at the visited center's clock (decision of the owner,
 * 2026-12-02): its zone comes in `$visitZones` (visitZones()), as the mark keeps the base's for its day.
 * The minutes worked always come from the instants, never from the clock: a day of 23 or 25 hours counts what passed.
 */
final class WorkedDay
{
    /**
     * @param  list<AttendanceMark>  $marks  the day's marks, in order of time
     * @param  array<string, string>  $visitZones  the zone of each visited center, by its id (visitZones())
     */
    public static function hours(CarbonImmutable $date, array $marks, ?AttendanceSchedule $schedule, int $lateTolerance = 0, bool $away = false, array $visitZones = []): DayHours
    {
        // With no schedule: the legal day shift, and Sunday as the rest day (art. 69; decision of the owner, 2026-11-30).
        $scheduled = match (true) {
            $schedule !== null => $schedule->minutes_by_weekday[$date->isoWeekday()] ?? 0,
            $date->isSunday() => 0,
            default => LegalLimits::dailyOrdinaryMinutes(ShiftType::Day),
        };
        $rest = $scheduled === 0;
        $late = $schedule === null || $rest || $away ? null : self::lateMinutes($date, $marks, $schedule->starts_by_weekday[$date->isoWeekday()] ?? null, $lateTolerance, $visitZones);

        // The part of the breaks that is time at the company's disposal (criterio 2.6, «Comida»): none with no rule, as before.
        $lunch = $schedule?->lunch_rule?->countedMinutes(self::breakMinutes($marks)) ?? 0;

        return new DayHours($date, self::minutes($marks) + $lunch, $scheduled, $rest, $late);
    }

    /**
     * The zones of the centers visited by the starts among these marks, by center id: what hours() reads a visit's lateness
     * with. One query for all of them, and none when no start was a visit (or the zones were already read).
     *
     * @param  list<AttendanceMark>  $marks
     * @return array<string, string>
     */
    public static function visitZones(array $marks): array
    {
        $centers = array_values(array_unique(array_filter(array_map(fn (AttendanceMark $mark): ?string => $mark->type === MarkType::Start ? $mark->visit_center_id : null, $marks))));

        return $centers === [] ? [] : resolve(Timezones::class)->forCenters($centers);
    }

    /**
     * The start agreed for a day begun on a visit to a center on another clock, as lateness reads it there (criterio 2.6), told
     * at the base's clock in minutes from the day's midnight, past 1440 on the next day: where la línea del día, drawn at the
     * base's clock, puts it. 09:00 of Tijuana is 660 in Mexico City in winter. Null when nothing moves: the day did not start on
     * a visit, has no start agreed, or the visited center keeps the base's clock (or its zone is not known).
     *
     * @param  list<AttendanceMark>  $marks
     * @param  array<string, string>  $visitZones  the zone of each visited center, by its id (visitZones())
     */
    public static function visitStart(CarbonImmutable $date, array $marks, ?int $start, array $visitZones): ?int
    {
        $first = array_find($marks, fn (AttendanceMark $mark): bool => $mark->type === MarkType::Start);
        $zone = $visitZones[$first->visit_center_id ?? ''] ?? null;

        if ($start === null || $first === null || $zone === null) {
            return null;
        }

        $day = $date->toDateString();
        $due = CarbonImmutable::parse($day, $zone)->setTime(intdiv($start, 60), $start % 60)->setTimezone($first->timezone);
        $at = $due->hour * 60 + $due->minute + ($due->toDateString() <=> $day) * 1440;

        return $at === $start ? null : $at;
    }

    /**
     * @param  list<AttendanceMark>  $marks
     * @param  array<string, string>  $visitZones
     */
    private static function lateMinutes(CarbonImmutable $date, array $marks, ?int $start, int $tolerance, array $visitZones): ?int
    {
        $first = array_find($marks, fn (AttendanceMark $mark): bool => $mark->type === MarkType::Start);

        if ($start === null || $first === null || $first->away_center_id !== null) {
            return null;
        }

        $at = $first->marked_at ?? throw new LogicException("Mark [{$first->id}] has no time.");
        // Local midnight plus the minutes: the day's own start, even when the mark falls after midnight (a night shift).
        // On a visit, the visited center's clock: the person keeps the schedule where they are (criterio 2.6).
        $zone = $visitZones[$first->visit_center_id ?? ''] ?? $first->timezone;
        $due = CarbonImmutable::parse($date->toDateString(), $zone)->setTime(intdiv($start, 60), $start % 60);
        $minutes = intdiv($at->getTimestamp() - $due->getTimestamp(), 60);

        return $minutes > $tolerance ? $minutes : 0;
    }

    /**
     * A day whose last mark is not its end: flagged for RH and the person, never closed by itself.
     *
     * @param  list<AttendanceMark>  $marks
     */
    public static function missingEnd(array $marks): bool
    {
        $open = false;

        foreach ($marks as $mark) {
            // A start while a stretch is still open: that one's end was forgotten (criterio 5.2).
            if ($open && $mark->type === MarkType::Start) {
                return true;
            }

            $open = $mark->type !== MarkType::End;
        }

        return $open;
    }

    /**
     * The day the person is still working: its last mark is the last one they have, from yesterday on (a night shift ends the day
     * after it started). It is not missing its end yet.
     *
     * @param  list<AttendanceMark>  $marks  the day's marks, in order of time
     * @param  string|null  $latestId  the person's last effective mark
     */
    public static function stillOpen(array $marks, CarbonImmutable $date, ?string $latestId, string $timezone): bool
    {
        return $marks !== [] && end($marks)->id === $latestId
            && $date->toDateString() >= CarbonImmutable::now($timezone)->subDay()->toDateString();
    }

    /**
     * The minutes of the day's breaks: from each break's start to the next mark (its end, or the day's end when the person
     * closed the day during it). What minutes() leaves out between marks. A stretch a new start follows lost its end: it
     * counts nothing.
     *
     * @param  list<AttendanceMark>  $marks  the day's marks, in order of time
     */
    public static function breakMinutes(array $marks): int
    {
        $seconds = 0;
        $since = null;

        foreach ($marks as $mark) {
            $at = $mark->marked_at ?? throw new LogicException("Mark [{$mark->id}] has no time.");
            $seconds += $since === null || $mark->type === MarkType::Start ? 0 : $at->getTimestamp() - $since->getTimestamp();
            $since = $mark->type === MarkType::BreakStart ? $at : null;
        }

        return intdiv($seconds, 60);
    }

    /**
     * The natural days (local dates, in the zone each stretch started) the day's worked stretches fall on, with time in each:
     * a shift from Saturday 22:00 to Sunday 06:00 worked on Sunday too (arts. 71 and 75 pay the day, not the start). A
     * stretch that ends at midnight sharp, or a break that runs past it, works none of the next day.
     *
     * @param  list<AttendanceMark>  $marks  the day's marks, in order of time
     * @return list<string> Y-m-d, in order
     */
    public static function naturalDates(array $marks): array
    {
        $dates = [];
        $since = null;

        foreach ($marks as $mark) {
            $at = $mark->marked_at ?? throw new LogicException("Mark [{$mark->id}] has no time.");

            if ($since !== null && $mark->type !== MarkType::Start && $at->greaterThan($since)) {
                for ($day = $since->startOfDay(); $day->lessThan($at->setTimezone($since->timezone)); $day = $day->addDay()) {
                    $dates[$day->toDateString()] = true;
                }
            }

            $since = in_array($mark->type, [MarkType::Start, MarkType::BreakEnd], true) ? $at->setTimezone($mark->timezone) : null;
        }

        return array_keys($dates);
    }

    /**
     * @param  list<AttendanceMark>  $marks
     */
    private static function minutes(array $marks): int
    {
        $seconds = 0;
        $since = null;

        foreach ($marks as $mark) {
            $at = $mark->marked_at ?? throw new LogicException("Mark [{$mark->id}] has no time.");
            // A start ends no stretch: one still open before it lost its end, and counts nothing.
            $seconds += $since === null || $mark->type === MarkType::Start ? 0 : $at->getTimestamp() - $since->getTimestamp();
            $since = in_array($mark->type, [MarkType::Start, MarkType::BreakEnd], true) ? $at : null;
        }

        return intdiv($seconds, 60);
    }
}
