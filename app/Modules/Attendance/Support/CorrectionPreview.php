<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use Carbon\CarbonImmutable;

/**
 * What approving a pending request of the queue would do, said before RH decides (board A3), from the rules that approving
 * runs: that day of the person in the record and the time asked; whether the approval would be refused for leaving the day
 * out of order (CorrectedSequence), whether the day would still miss its end (WorkedDay::missingEnd), the confirmed weeks it
 * would reopen (TouchedWeeks, ReopenWeeks), and how the day counts (no schedule, or a rest day of it). Marks as local times
 * and types only: never a position or a device. And what backs it or not in the person's own record (CorrectionSupport).
 * A request already resolved has nothing to preview.
 *
 * The day is the one the mark belongs to: its own date for a start; for the rest, the date of the last start within the
 * 24 h before it (a night that ends after midnight belongs to the day it began, art. 68 puts no day above 12 h).
 */
final class CorrectionPreview
{
    private const int NIGHT_REACH_HOURS = 24; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * @return array{day: array{date: string, marks: list<array{type: string, time: string, nextDay: bool}>, asked: array{type: string, time: string, nextDay: bool}}, effect: array{sequenceOk: bool, afterApproval: string, reopensWeeks: list<string>, noSchedule: bool, restDay: bool}, support: array<string, mixed>}|null
     */
    public static function of(CorrectionRequest $request, string $timezone): ?array
    {
        if ($request->status !== CorrectionStatus::Pending) {
            return null;
        }

        $employee = $request->employee_id;
        $asked = $request->proposed_at;
        $original = $request->mark_id === null ? null : EffectiveMarks::of($employee)->whereKey($request->mark_id)->first();
        $date = self::dayOf($employee, $original, $request->type, $asked, $timezone);
        $schedules = ScheduleTimeline::of([$employee]);
        $marks = EffectiveMarks::byDayBetween([$employee], $date, $date, $schedules)[$employee][$date->toDateString()] ?? [];
        $schedule = $schedules->on($employee, $date);

        return [
            'day' => [
                'date' => $date->toDateString(),
                'marks' => array_map(fn (AttendanceMark $mark): array => self::point($mark->type, ($mark->marked_at ?? $asked)->setTimezone($mark->timezone), $date), $marks),
                // Asked at the hour where the mark was taken, or the center's for a mark added (CorrectionRequestController).
                'asked' => self::point($request->type, $asked->setTimezone($original->timezone ?? $timezone), $date),
            ],
            'effect' => [
                'sequenceOk' => CorrectedSequence::follows($employee, $original, $request->type, $asked),
                'afterApproval' => self::afterApproval($marks, $original, $request, $asked),
                'reopensWeeks' => self::reopensWeeks($employee, $original, $asked, $timezone),
                'noSchedule' => $schedule === null,
                'restDay' => WorkedDay::hours($date, [], $schedule)->restDay,
            ],
            'support' => CorrectionSupport::of($request, $date, $schedules, $timezone),
        ];
    }

    /** The local date the mark belongs to. */
    private static function dayOf(string $employeeId, ?AttendanceMark $original, MarkType $type, CarbonImmutable $asked, string $zone): CarbonImmutable
    {
        $start = $type === MarkType::Start ? null : EffectiveMarks::of($employeeId)
            ->when($original, fn ($query, AttendanceMark $mark) => $query->whereKeyNot($mark->id))
            ->where('type', MarkType::Start)->where('marked_at', '<=', $asked->utc())->where('marked_at', '>', $asked->subHours(self::NIGHT_REACH_HOURS)->utc())
            ->latest('marked_at')->first(['marked_at'])?->marked_at;

        return CarbonImmutable::parse(($start ?? $asked)->setTimezone($zone)->toDateString(), $zone);
    }

    /**
     * @param  CarbonImmutable  $local  the instant in the zone it is shown in
     * @return array{type: string, time: string, nextDay: bool}
     */
    private static function point(MarkType $type, CarbonImmutable $local, CarbonImmutable $date): array
    {
        return ['type' => $type->value, 'time' => $local->format('H:i'), 'nextDay' => $local->toDateString() !== $date->toDateString()];
    }

    /**
     * 'complete' when the day, once approved, ends with its end; 'missing_end' when its last mark is not an end.
     *
     * @param  list<AttendanceMark>  $marks
     */
    private static function afterApproval(array $marks, ?AttendanceMark $original, CorrectionRequest $request, CarbonImmutable $asked): string
    {
        $after = array_values(array_filter($marks, fn (AttendanceMark $mark): bool => $mark->id !== $original?->id));
        $after[] = (new AttendanceMark)->forceFill(['type' => $request->type, 'marked_at' => $asked]);
        usort($after, fn (AttendanceMark $a, AttendanceMark $b): int => $a->marked_at <=> $b->marked_at);

        return WorkedDay::missingEnd($after) ? 'missing_end' : 'complete';
    }

    /**
     * The Mondays of the answered weeks, confirmed or disputed, the approval would reopen.
     *
     * @return list<string>
     */
    private static function reopensWeeks(string $employeeId, ?AttendanceMark $original, CarbonImmutable $asked, string $timezone): array
    {
        $weeks = TouchedWeeks::of($employeeId, array_values(array_filter([$original?->marked_at, $asked])), $timezone);

        $answered = WeeklyConfirmation::query()->where('employee_id', $employeeId)->whereIn('week_start', $weeks)
            ->whereIn('status', [WeekStatus::Confirmed, WeekStatus::Disputed])->orderBy('week_start')->get(['week_start']);

        return array_values($answered->map(fn (WeeklyConfirmation $week): string => $week->week_start->toDateString())->all());
    }
}
