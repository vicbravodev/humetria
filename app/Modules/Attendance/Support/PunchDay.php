<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use LogicException;

/**
 * What the screen of Marcar shows a person: the marks of their day (type and local time only, never where) and what may
 * come next (MarkSequence, the one place the sequence is written). Their day is today's in the zone of their
 * center, reaching back to its start when it began before midnight and is still open or ended today. Each mark shows the
 * time and date of the place it was taken (a mark at 00:00 says its own day, never the one before), with its zone when that
 * is not their center's («14:00 · hora de Tijuana»).
 */
final class PunchDay
{
    /**
     * The marks of the person's day, in order of time (see the class), and what may come next (MarkSequence). A day whose end
     * was forgotten is not reached back to: its marks are no longer the day of Marcar.
     *
     * @param  string  $timezone  the zone of the person's center
     * @return array{Collection<int, AttendanceMark>, list<MarkType>}
     */
    public static function day(string $employeeId, string $timezone): array
    {
        $now = CarbonImmutable::now();
        // Bound in UTC: a Carbon binding loses its offset and the database session is UTC.
        $from = $now->setTimezone($timezone)->startOfDay()->utc();
        $last = EffectiveMarks::of($employeeId)->latest('marked_at')->first(['type', 'marked_at']);
        $next = MarkType::allowedAfter($last?->type);

        if ($last !== null && ($last->type !== MarkType::End || $last->marked_at?->greaterThanOrEqualTo($from) === true)) {
            $start = EffectiveMarks::of($employeeId)->where('type', MarkType::Start)->latest('marked_at')->first(['marked_at'])?->marked_at;
            $next = MarkSequence::allowed($last->type, $last->type === MarkType::End ? null : $start, $now);
            $forgotten = $last->type !== MarkType::End && $next === [MarkType::Start];
            $from = ! $forgotten && $start !== null && $start->lessThan($from) ? $start->utc() : $from;
        }

        return [EffectiveMarks::of($employeeId)->where('marked_at', '>=', $from)->orderBy('marked_at')->get(['type', 'marked_at', 'timezone', 'away_center_id', 'visit_center_id', 'method', 'credential_id', 'zone_id']), $next];
    }

    /**
     * What Marcar suggests next (spec 4): whether the day had a break since its start, whether more than 60 minutes of the
     * schedule are left (null with no schedule or on a rest day), and whether a start now would be a return (ReturnToWork).
     * The minutes are WorkedDay's, with the stretch still open closed at now: what RH would read if the person marked their end
     * now. With `$detail` (only for the person of the session) also the marks, the minutes worked and those scheduled, and the
     * schedule of today («Su jornada: 8 h desde las 9:00»).
     *
     * @param  string  $timezone  the zone of the person's center
     * @return array{hadBreak: bool, early: bool|null, returning: bool, marks?: list<array{type: string, time: string, date: string, clock: string|null}>, workedMinutes?: int, scheduledMinutes?: int|null, schedule?: array{minutes: int, startsAt: string|null}|null}
     */
    public static function progress(string $employeeId, string $timezone, bool $detail): array
    {
        [$marks, $next] = self::day($employeeId, $timezone);
        $day = array_values($marks->all());
        $first = array_find($day, fn (AttendanceMark $mark): bool => $mark->type === MarkType::Start);
        [$worked, $scheduled] = $first === null ? [0, null] : self::minutes($employeeId, $day, $first, $timezone);

        return [
            // A break since the day's last start: a return after the end begins without one.
            'hadBreak' => array_reduce($day, fn (bool $had, AttendanceMark $mark): bool => $mark->type !== MarkType::Start && ($had || $mark->type === MarkType::BreakStart), false),
            'early' => $scheduled === null ? null : $scheduled - $worked > 60,
            'returning' => $next === [MarkType::Start] && ReturnToWork::applies($employeeId, CarbonImmutable::now(), $timezone),
            ...($detail ? ['marks' => self::shown($marks, $timezone), 'workedMinutes' => $worked, 'scheduledMinutes' => $scheduled, 'schedule' => self::today($employeeId, $timezone)] : []),
        ];
    }

    /**
     * The schedule of the person today, in the zone of their center: its minutes and, when RH set it, the time it starts. Null with
     * no schedule or on a rest day.
     *
     * @return array{minutes: int, startsAt: string|null}|null
     */
    private static function today(string $employeeId, string $timezone): ?array
    {
        $today = CarbonImmutable::now($timezone);
        $schedule = ScheduleTimeline::of([$employeeId])->on($employeeId, $today);
        $minutes = $schedule?->minutes_by_weekday[$today->isoWeekday()] ?? 0;
        $starts = $schedule?->starts_by_weekday[$today->isoWeekday()] ?? null;

        return $minutes === 0 ? null : ['minutes' => $minutes, 'startsAt' => $starts === null ? null : sprintf('%02d:%02d', intdiv($starts, 60), $starts % 60)];
    }

    /**
     * The minutes worked in the day, with a stretch still open closed now, and those the schedule of the date it started sets: null
     * with no schedule (not the legal day WorkedDay holds such a person to) or on a rest day.
     *
     * @param  list<AttendanceMark>  $day
     * @return array{int, int|null}
     */
    private static function minutes(string $employeeId, array $day, AttendanceMark $first, string $timezone): array
    {
        $date = ($first->marked_at ?? throw new LogicException('A mark has no time.'))->setTimezone($timezone);
        $schedule = ScheduleTimeline::of([$employeeId])->on($employeeId, $date);
        $open = ($day[count($day) - 1] ?? null)?->type === MarkType::End ? [] : [(new AttendanceMark)->forceFill(['type' => MarkType::End, 'marked_at' => CarbonImmutable::now()])];
        $hours = WorkedDay::hours($date, [...$day, ...$open], $schedule);

        return [$hours->workedMinutes, $schedule === null || $hours->restDay ? null : $hours->scheduledMinutes];
    }

    /**
     * @param  string  $timezone  the zone of the person's center
     * @return array{marks: list<array{type: string, time: string, date: string, clock: string|null}>, next: list<string>}
     */
    public static function of(string $employeeId, string $timezone): array
    {
        [$marks, $next] = self::day($employeeId, $timezone);

        return [
            'marks' => self::shown($marks, $timezone),
            'next' => array_map(fn (MarkType $type): string => $type->value, $next),
        ];
    }

    /**
     * The marks as the screen shows them: type and the time of where each was taken, never where.
     *
     * @param  Collection<int, AttendanceMark>  $marks
     * @return list<array{type: string, time: string, date: string, clock: string|null}>
     */
    private static function shown(Collection $marks, string $timezone): array
    {
        return array_values($marks->map(function (AttendanceMark $mark) use ($timezone): array {
            $at = ($mark->marked_at ?? throw new LogicException('A mark has no time.'))->setTimezone($mark->timezone);

            return [
                'type' => $mark->type->value,
                'time' => $at->format('H:i'),
                'date' => $at->toDateString(),
                // The zone of a mark taken elsewhere, for the screen to say whose hour it is; null at their own.
                'clock' => $mark->timezone === $timezone ? null : $mark->timezone,
            ];
        })->all());
    }
}
