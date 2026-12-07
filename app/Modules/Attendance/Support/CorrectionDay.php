<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\CorrectionChange;
use App\Modules\Attendance\Models\AttendanceMark;
use Carbon\CarbonImmutable;

/**
 * The day of the shift each change of a record belongs to, read as «Mi semana» reads days (EffectiveMarks): for a mark that
 * is corrected, the day it is in; for one added, the day it falls in once all the changes are made, so that the two ends of
 * a forgotten night shift are one day.
 */
final class CorrectionDay
{
    /**
     * @param  non-empty-list<CorrectionChange>  $changes
     * @param  array<string, AttendanceMark>  $originals  the person's effective marks the changes name, by id
     * @param  string  $zone  the zone of a mark added
     * @return list<string> Y-m-d, in the order of the changes
     */
    public static function of(string $employeeId, array $changes, array $originals, string $zone): array
    {
        $times = [
            ...array_map(fn (CorrectionChange $change): CarbonImmutable => $change->at, $changes),
            ...array_values(array_filter(array_map(fn (AttendanceMark $mark): ?CarbonImmutable => $mark->marked_at, $originals))),
        ];
        $schedules = ScheduleTimeline::of([$employeeId]);
        $recorded = EffectiveMarks::byDayBetween([$employeeId], min($times)->subDays(2), max($times)->addDays(2), $schedules)[$employeeId];

        $was = [];
        $after = [];
        foreach ($recorded as $day => $marks) {
            foreach ($marks as $mark) {
                if (isset($originals[$mark->id])) {
                    $was[$mark->id] = $day;
                } else {
                    $after[] = $mark;
                }
            }
        }

        $made = array_map(fn (CorrectionChange $change): AttendanceMark => new AttendanceMark([
            'employee_id' => $employeeId,
            'type' => $change->type,
            'marked_at' => $change->at->utc(),
            'timezone' => ($originals[$change->markId ?? ''] ?? null)->timezone ?? $zone,
        ]), $changes);
        $after = [...$after, ...$made];
        usort($after, fn (AttendanceMark $a, AttendanceMark $b): int => $a->marked_at <=> $b->marked_at);

        $becomes = [];
        foreach (EffectiveMarks::days($after, $schedules) as $day => $marks) {
            foreach ($marks as $mark) {
                $becomes[spl_object_id($mark)] = $day;
            }
        }

        return array_map(
            fn (CorrectionChange $change, AttendanceMark $mark): string => $was[$change->markId ?? ''] ?? $becomes[spl_object_id($mark)],
            $changes,
            $made,
        );
    }
}
