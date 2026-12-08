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

        return [EffectiveMarks::of($employeeId)->where('marked_at', '>=', $from)->orderBy('marked_at')->get(['type', 'marked_at', 'timezone', 'method', 'credential_id', 'zone_id']), $next];
    }

    /**
     * @param  string  $timezone  the zone of the person's center
     * @return array{marks: list<array{type: string, time: string, date: string, clock: string|null}>, next: list<string>}
     */
    public static function of(string $employeeId, string $timezone): array
    {
        [$marks, $next] = self::day($employeeId, $timezone);

        return [
            'marks' => array_values($marks->map(function (AttendanceMark $mark) use ($timezone): array {
                $at = ($mark->marked_at ?? throw new LogicException('A mark has no time.'))->setTimezone($mark->timezone);

                return [
                    'type' => $mark->type->value,
                    'time' => $at->format('H:i'),
                    'date' => $at->toDateString(),
                    // The zone of a mark taken elsewhere, for the screen to say whose hour it is; null at their own.
                    'clock' => $mark->timezone === $timezone ? null : $mark->timezone,
                ];
            })->all()),
            'next' => array_map(fn (MarkType $type): string => $type->value, $next),
        ];
    }
}
