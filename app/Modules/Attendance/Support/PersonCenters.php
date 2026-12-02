<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\AttendancePersonCenter;
use App\Modules\Tenancy\Contracts\WorkCenters;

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
        return self::read($bases)[0];
    }

    /**
     * The centers `$employeeId`, based at `$baseId`, may also mark in, with their names, as a field's options.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function named(string $employeeId, string $baseId): array
    {
        [$centers, $names] = self::read([$employeeId => $baseId]);

        return array_map(fn (string $id): array => ['value' => $id, 'label' => $names[$id] ?? ''], $centers[$employeeId]);
    }

    /**
     * One query for the rows, and the company's centers only when there is some row.
     *
     * @param  array<string, string>  $bases
     * @return array{0: array<string, list<string>>, 1: array<string, string>} the ids by employee, and the active centers' names by id
     */
    private static function read(array $bases): array
    {
        $centers = array_fill_keys(array_keys($bases), []);
        $rows = $bases === [] ? [] : AttendancePersonCenter::query()->whereIn('employee_id', array_keys($bases))->orderBy('slot')->get(['employee_id', 'work_center_id'])->all();

        if ($rows === []) {
            return [$centers, []];
        }

        $names = [];

        foreach (resolve(WorkCenters::class)->all() as $center) {
            if (! $center->archived) {
                $names[$center->id] = $center->name;
            }
        }

        foreach ($rows as $row) {
            if (isset($names[$row->work_center_id]) && $row->work_center_id !== $bases[$row->employee_id]) {
                $centers[$row->employee_id][] = $row->work_center_id;
            }
        }

        return [$centers, $names];
    }
}
