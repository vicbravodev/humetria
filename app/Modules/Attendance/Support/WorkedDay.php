<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\DayHours;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * One day of a person from its marks (EffectiveMarks::byDay): the minutes worked net of the breaks, only between marks
 * (a stretch still open counts nothing, nobody closes it for the person), against the minutes their schedule set for its
 * weekday. A weekday the schedule leaves at 0 is a rest day. A person with no schedule yet is held to the legal daily
 * maximum of a day shift (art. 61) and rests on Sunday (art. 69): a Sunday they work is a rest day worked (art. 73).
 *
 * The lateness is informational (criterios 2.6): the minutes between the schedule's start time for the weekday and the day's
 * first start mark, once the company's tolerance (inclusive) has passed; 0 within it, null with no start time, no start
 * mark, a rest day or an approved absence. It never changes the minutes worked or scheduled. The start time is wall
 * time of the person's center, read in the zone the start was taken (a center that later changes zone keeps its old
 * days right); a start taken at another center (a trip, «fuera de su centro») is not measured against the shift: null.
 * The minutes worked always come from the instants, never from the clock: a day of 23 or 25 hours counts what passed.
 */
final class WorkedDay
{
    /**
     * @param  list<AttendanceMark>  $marks  the day's marks, in order of time
     */
    public static function hours(CarbonImmutable $date, array $marks, ?AttendanceSchedule $schedule, int $lateTolerance = 0, bool $away = false): DayHours
    {
        // With no schedule: the legal day shift, and Sunday as the rest day (art. 69; decision of the owner, 2026-11-30).
        $scheduled = match (true) {
            $schedule !== null => $schedule->minutes_by_weekday[$date->isoWeekday()] ?? 0,
            $date->isSunday() => 0,
            default => LegalLimits::dailyOrdinaryMinutes(ShiftType::Day),
        };
        $rest = $scheduled === 0;
        $late = $schedule === null || $rest || $away ? null : self::lateMinutes($date, $marks, $schedule->starts_by_weekday[$date->isoWeekday()] ?? null, $lateTolerance);

        return new DayHours($date, self::minutes($marks), $scheduled, $rest, $late);
    }

    /**
     * @param  list<AttendanceMark>  $marks
     */
    private static function lateMinutes(CarbonImmutable $date, array $marks, ?int $start, int $tolerance): ?int
    {
        $first = array_find($marks, fn (AttendanceMark $mark): bool => $mark->type === MarkType::Start);

        if ($start === null || $first === null || $first->away_center_id !== null) {
            return null;
        }

        $at = $first->marked_at ?? throw new LogicException("Mark [{$first->id}] has no time.");
        // Local midnight plus the minutes: the day's own start, even when the mark falls after midnight (a night shift).
        $due = CarbonImmutable::parse($date->toDateString(), $first->timezone)->setTime(intdiv($start, 60), $start % 60);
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
