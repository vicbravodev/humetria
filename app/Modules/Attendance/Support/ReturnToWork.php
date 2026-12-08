<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use Carbon\CarbonImmutable;

/**
 * «Regresé a trabajar» (criterio 5.2, v0.18): a new start after a day closed with its end is a return when it falls on the same
 * working day, or less than 8 h after the end and not within the shift window of the start time of another day. The working
 * day of an instant is the date whose start time is within `attendance.shift_start_window_hours` of it (the nearest, its own
 * date first), or its local date with none, as EffectiveMarks reads a start. A day whose end was forgotten is not closed.
 */
final class ReturnToWork
{
    /** Less than this after the end, a start on another date is still a return. */
    private const int WINDOW_SECONDS = 8 * 3600;

    public static function is(CarbonImmutable $start, CarbonImmutable $closedStart, CarbonImmutable $closedEnd, ?AttendanceSchedule $schedule, string $timezone): bool
    {
        $closedDay = self::shiftDay($closedStart, $schedule, $timezone) ?? $closedStart->setTimezone($timezone)->toDateString();
        $shiftDay = self::shiftDay($start, $schedule, $timezone);

        if (($shiftDay ?? $start->setTimezone($timezone)->toDateString()) === $closedDay) {
            return true;
        }

        return $shiftDay === null && $start->getTimestamp() - $closedEnd->getTimestamp() < self::WINDOW_SECONDS;
    }

    /** Whether a start of the person now would be a return, by the marks in effect and the schedule of the day. */
    public static function applies(string $employeeId, CarbonImmutable $at, string $timezone): bool
    {
        $end = EffectiveMarks::of($employeeId)->latest('marked_at')->first(['type', 'marked_at']);
        $closedEnd = $end?->type === MarkType::End ? $end->marked_at : null;
        $closedStart = $closedEnd === null ? null
            : EffectiveMarks::of($employeeId)->where('type', MarkType::Start)->latest('marked_at')->first(['marked_at'])?->marked_at;

        return $closedEnd !== null && $closedStart !== null
            && self::is($at, $closedStart, $closedEnd, ScheduleTimeline::of([$employeeId])->on($employeeId, $at->setTimezone($timezone)), $timezone);
    }

    /**
     * Which of one person's marks in effect, in order of time, are a start that returns to work: the mark right before it is
     * an end, and the day that end closed began at the last start before it. Each start is read with the schedule of its local
     * date, in the zone it was taken, made at the center's tablet or without a connection too (none of them asks why). No query.
     *
     * @param  list<AttendanceMark>  $marks
     * @return array<string, true> by mark id
     */
    public static function among(array $marks, ?ScheduleTimeline $schedules): array
    {
        $returns = [];
        [$previous, $lastStart] = [null, null];

        foreach ($marks as $mark) {
            $at = $mark->marked_at;

            if ($mark->type === MarkType::Start && $at !== null) {
                $closedEnd = $previous?->type === MarkType::End ? $previous->marked_at : null;

                if ($closedEnd !== null && $lastStart !== null && self::is($at, $lastStart, $closedEnd, $schedules?->on($mark->employee_id, $at->setTimezone($mark->timezone)), $mark->timezone)) {
                    $returns[$mark->id] = true;
                }

                $lastStart = $at;
            }

            $previous = $mark;
        }

        return $returns;
    }

    /**
     * What the person wrote on returning, by mark id, for whoever manages the registro only: a correction keeps no reason, so
     * one of a return RH corrected is read from the mark the person made, down its chain of corrections (one query a link,
     * and none when no return was corrected). A return with none written (at the tablet, without a connection) is left out.
     *
     * @param  list<AttendanceMark>  $returns
     * @return array<string, string>
     */
    public static function reasons(array $returns): array
    {
        [$reasons, $pending] = [[], []];

        foreach ($returns as $mark) {
            if ($mark->return_reason !== null) {
                $reasons[$mark->id] = $mark->return_reason;
            } elseif ($mark->corrects_mark_id !== null) {
                $pending[$mark->id] = $mark->corrects_mark_id;
            }
        }

        while ($pending !== []) {
            $links = AttendanceMark::query()->whereIn('id', array_values($pending))->get(['id', 'corrects_mark_id', 'return_reason'])->keyBy('id');

            foreach ($pending as $id => $linked) {
                $link = $links->get($linked);
                unset($pending[$id]);

                if ($link?->return_reason !== null) {
                    $reasons[$id] = $link->return_reason;
                } elseif ($link?->corrects_mark_id !== null) {
                    $pending[$id] = $link->corrects_mark_id;
                }
            }
        }

        return $reasons;
    }

    /** The date whose shift starts nearest the instant, within the window; null when none does. */
    private static function shiftDay(CarbonImmutable $at, ?AttendanceSchedule $schedule, string $timezone): ?string
    {
        $local = $at->setTimezone($timezone);
        $window = config()->integer('attendance.shift_start_window_hours') * 3600;
        [$day, $nearest] = [null, PHP_INT_MAX];

        foreach ([$local, $local->subDay(), $local->addDay()] as $date) {
            $weekday = $date->isoWeekday();
            $start = ($schedule?->minutes_by_weekday[$weekday] ?? 0) > 0 ? $schedule?->starts_by_weekday[$weekday] ?? null : null;

            if ($start === null) {
                continue;
            }

            $distance = abs($at->getTimestamp() - $date->setTime(intdiv($start, 60), $start % 60)->getTimestamp());

            if ($distance <= $window && $distance < $nearest) {
                [$day, $nearest] = [$date->toDateString(), $distance];
            }
        }

        return $day;
    }
}
