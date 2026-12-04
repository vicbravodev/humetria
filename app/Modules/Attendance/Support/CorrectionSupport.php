<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceOfflineMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\CorrectionRequest;
use Carbon\CarbonImmutable;

/**
 * «Qué la respalda» (board Corrección): what the person's own record says around a pending request, for RH to weigh it.
 * Their schedule that day (start time and minutes); on how many of the last 4 same weekdays they took a mark of the type
 * asked, and between which local times (the first of the day; for an end, the last); the deliveries of their phone declared
 * that day that were not accepted, with their reason (OfflineMarkPages keeps them 35 days); how many requests they asked
 * before this one in the same month, and of the same type; and how many whole hours after the time asked they asked for it.
 * Times and counts only: never a position, a device or what anybody wrote. Three queries.
 */
final class CorrectionSupport
{
    private const int WEEKS = 4;

    private const int DELIVERIES = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * @return array{schedule: array{start: string|null, minutes: int}|null, pattern: array{weeks: int, days: int, earliest: string|null, latest: string|null}, notAccepted: list<array{type: string, time: string, reason: string|null}>, previous: array{month: string, total: int, sameType: int}, askedAfterHours: int}
     */
    public static function of(CorrectionRequest $request, CarbonImmutable $date, ScheduleTimeline $schedules, string $zone): array
    {
        $schedule = $schedules->on($request->employee_id, $date);

        return [
            'schedule' => $schedule === null ? null : self::schedule($schedule, $date),
            'pattern' => self::pattern($request, $date, $schedules),
            'notAccepted' => self::notAccepted($request->employee_id, $date, $zone),
            'previous' => self::previous($request, $zone),
            'askedAfterHours' => max(0, intdiv($request->created_at->getTimestamp() - $request->proposed_at->getTimestamp(), 3600)),
        ];
    }

    /** @return array{start: string|null, minutes: int} */
    private static function schedule(AttendanceSchedule $schedule, CarbonImmutable $date): array
    {
        $start = $schedule->starts_by_weekday[$date->isoWeekday()] ?? null;

        return ['start' => $start === null ? null : self::clock($start), 'minutes' => $schedule->minutes_by_weekday[$date->isoWeekday()] ?? 0];
    }

    /** @return array{weeks: int, days: int, earliest: string|null, latest: string|null} */
    private static function pattern(CorrectionRequest $request, CarbonImmutable $date, ScheduleTimeline $schedules): array
    {
        $byDay = EffectiveMarks::byDayBetween([$request->employee_id], $date->subWeeks(self::WEEKS), $date->subWeek(), $schedules)[$request->employee_id] ?? [];
        $minutes = [];

        foreach (range(1, self::WEEKS) as $weeks) {
            $day = $date->subWeeks($weeks);
            $ofType = array_values(array_filter($byDay[$day->toDateString()] ?? [], fn (AttendanceMark $mark): bool => $mark->type === $request->type));
            $mark = $request->type === MarkType::End ? end($ofType) : ($ofType[0] ?? false);

            if ($mark instanceof AttendanceMark && $mark->marked_at !== null) {
                // From the local midnight of its day: an end after midnight reads past 24:00, not before the morning.
                $minutes[] = intdiv($mark->marked_at->getTimestamp() - CarbonImmutable::parse($day->toDateString(), $mark->timezone)->getTimestamp(), 60);
            }
        }

        return [
            'weeks' => self::WEEKS,
            'days' => count($minutes),
            'earliest' => $minutes === [] ? null : self::clock(min($minutes)),
            'latest' => $minutes === [] ? null : self::clock(max($minutes)),
        ];
    }

    /** @return list<array{type: string, time: string, reason: string|null}> */
    private static function notAccepted(string $employeeId, CarbonImmutable $date, string $zone): array
    {
        $start = CarbonImmutable::parse($date->toDateString(), $zone);

        return array_values(OfflineMarkPages::rejected()->where('employee_id', $employeeId)
            ->where('declared_at', '>=', $start->utc())->where('declared_at', '<', $start->addDay()->utc())
            ->orderBy('declared_at')->orderBy('id')->limit(self::DELIVERIES)->get(['mark_type', 'declared_at', 'reason'])
            ->map(fn (AttendanceOfflineMark $delivery): array => [
                'type' => $delivery->mark_type->value,
                'time' => $delivery->declared_at->setTimezone($zone)->format('H:i'),
                'reason' => $delivery->reason?->value,
            ])->all());
    }

    /** @return array{month: string, total: int, sameType: int} */
    private static function previous(CorrectionRequest $request, string $zone): array
    {
        $asked = $request->created_at->setTimezone($zone);
        $counts = CorrectionRequest::query()->toBase()->where('employee_id', $request->employee_id)->where('id', '!=', $request->id)
            ->where('created_at', '<', $request->created_at)->where('created_at', '>=', $asked->startOfMonth()->utc())
            ->selectRaw('count(*) as total, count(*) filter (where type = ?) as same', [$request->type->value])->first();

        return [
            'month' => $asked->format('Y-m'),
            'total' => is_object($counts) && is_int($counts->total ?? null) ? $counts->total : 0,
            'sameType' => is_object($counts) && is_int($counts->same ?? null) ? $counts->same : 0,
        ];
    }

    /** «08:00» from minutes past local midnight, a day later read on the clock. */
    private static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }
}
