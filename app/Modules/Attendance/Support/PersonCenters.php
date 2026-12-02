<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\AttendancePersonCenter;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;

/**
 * The centers each person may also mark in (criterio 4.2), in the order RH chose them: never their base (the center of their
 * record, which Organization may change) nor an archived center, whatever rows are kept. Every reader goes through here.
 */
final class PersonCenters
{
    /** @return list<string> the ids of the centers `$employeeId`, based at `$baseId`, may also mark in */
    public static function of(string $employeeId, string $baseId): array
    {
        return self::forMany([$employeeId => $baseId])[$employeeId];
    }

    /**
     * @param  array<string, string>  $bases  the base center of each person, by employee id
     * @return array<string, list<string>> by employee id, in the order given: one query, and the company's centers
     */
    public static function forMany(array $bases): array
    {
        $rows = $bases === [] ? [] : AttendancePersonCenter::query()->whereIn('employee_id', array_keys($bases))->orderBy('slot')->get(['employee_id', 'work_center_id'])->all();
        $active = array_flip(array_map(fn (WorkCenterSummary $center): string => $center->id, array_filter(resolve(WorkCenters::class)->all(), fn (WorkCenterSummary $center): bool => ! $center->archived)));
        $centers = array_fill_keys(array_keys($bases), []);

        foreach ($rows as $row) {
            if (isset($active[$row->work_center_id]) && $row->work_center_id !== $bases[$row->employee_id]) {
                $centers[$row->employee_id][] = $row->work_center_id;
            }
        }

        return $centers;
    }
}
