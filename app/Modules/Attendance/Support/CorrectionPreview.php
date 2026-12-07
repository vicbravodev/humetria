<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\CorrectionChange;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use Carbon\CarbonImmutable;

/**
 * A day of the queue as RH decides it (board A3), from the rules that approving runs: the person's marks of that day in the
 * record and, while something waits, what approving all of it would do: whether it would be refused for leaving the record
 * out of order (CorrectedSequence), the answered weeks it would reopen (TouchedWeeks, ReopenWeeks), how the day counts (no
 * schedule, or a rest day of it) and what backs it or not in the person's own record (CorrectionSupport). Marks as local
 * times and types only: never a position or a device. A day with nothing waiting has nothing to preview.
 */
final class CorrectionPreview
{
    /**
     * @param  non-empty-list<CorrectionRequest>  $requests  those of one person's day, in order of the time proposed
     * @return array{record: list<array{id: string, type: string, time: string, nextDay: bool}>, effect: array{sequenceOk: bool, reopensWeeks: list<string>, noSchedule: bool, restDay: bool}|null, support: array<string, mixed>|null}
     */
    public static function of(array $requests, string $timezone): array
    {
        $employee = $requests[0]->employee_id;
        $date = CarbonImmutable::parse($requests[0]->dayDate(), $timezone);
        $schedules = ScheduleTimeline::of([$employee]);
        $marks = EffectiveMarks::byDayBetween([$employee], $date, $date, $schedules)[$employee][$date->toDateString()] ?? [];
        $record = array_map(function (AttendanceMark $mark) use ($date): array {
            $local = $mark->marked_at?->setTimezone($mark->timezone);

            return ['id' => $mark->id, 'type' => $mark->type->value, 'time' => $local?->format('H:i') ?? '', 'nextDay' => $local?->toDateString() !== $date->toDateString()];
        }, $marks);
        $waiting = array_values(array_filter($requests, fn (CorrectionRequest $request): bool => $request->status === CorrectionStatus::Pending));

        if ($waiting === []) {
            return ['record' => $record, 'effect' => null, 'support' => null];
        }

        $ids = array_values(array_filter(array_map(fn (CorrectionRequest $request): ?string => $request->mark_id, $waiting)));
        $originals = $ids === [] ? [] : array_values(EffectiveMarks::of($employee)->whereKey($ids)->get()->all());
        $effective = array_map(fn (AttendanceMark $mark): string => $mark->id, $originals);
        // A mark corrected since it was asked is no longer there to move: judged as one added.
        $changes = array_map(fn (CorrectionRequest $request): CorrectionChange => new CorrectionChange(in_array($request->mark_id, $effective, true) ? $request->mark_id : null, $request->type, $request->proposed_at), $waiting);
        $times = [
            ...array_map(fn (CorrectionRequest $request): CarbonImmutable => $request->proposed_at, $waiting),
            ...array_values(array_filter(array_map(fn (AttendanceMark $mark): ?CarbonImmutable => $mark->marked_at, $originals))),
        ];
        $schedule = $schedules->on($employee, $date);
        // The one that has waited longest, the first of them as asked.
        $first = $waiting;
        usort($first, fn (CorrectionRequest $a, CorrectionRequest $b): int => $a->created_at <=> $b->created_at);

        return [
            'record' => $record,
            'effect' => [
                'sequenceOk' => CorrectedSequence::misfit($employee, $changes) === null,
                'reopensWeeks' => self::reopensWeeks($employee, $times, $timezone),
                'noSchedule' => $schedule === null,
                'restDay' => WorkedDay::hours($date, [], $schedule)->restDay,
            ],
            'support' => CorrectionSupport::of($first[0], $date, $schedules, $timezone),
        ];
    }

    /**
     * The Mondays of the answered weeks, confirmed or disputed, the approval would reopen.
     *
     * @param  list<CarbonImmutable>  $times  of the marks moved or added
     * @return list<string>
     */
    private static function reopensWeeks(string $employeeId, array $times, string $timezone): array
    {
        $answered = WeeklyConfirmation::query()->where('employee_id', $employeeId)->whereIn('week_start', TouchedWeeks::of($employeeId, $times, $timezone))
            ->whereIn('status', [WeekStatus::Confirmed, WeekStatus::Disputed])->orderBy('week_start')->get(['week_start']);

        return array_values($answered->map(fn (WeeklyConfirmation $week): string => $week->week_start->toDateString())->all());
    }
}
