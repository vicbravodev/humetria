<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Modules\Organization\Events\EmployeeMoved;
use App\Modules\Organization\Events\EmployeeStartDateChanged;
use App\Modules\Organization\Models\Employee;

/**
 * Where a person works and what they do, as editing and moving them change it: the same audit fields and the same rule for
 * when they moved.
 */
final class Placement
{
    /** What the audit trail keeps with its before and after: where they work, their job title, area and level. */
    public const array FIELDS = ['work_center_id', 'job_title', 'area_id', 'job_grade_id'];

    /** @return array<string, mixed> */
    public static function snapshot(Employee $employee): array
    {
        return $employee->only(self::FIELDS);
    }

    /**
     * Only the ids and the job title, never the person's name or contact: what was and what is, field by field.
     *
     * @param  array<string, mixed>  $before
     * @return array<string, array{before: mixed, after: mixed}>
     */
    public static function diff(array $before, Employee $employee): array
    {
        $changes = [];
        foreach (self::snapshot($employee) as $field => $after) {
            if ($after !== $before[$field]) {
                $changes[$field] = ['before' => $before[$field], 'after' => $after];
            }
        }

        return $changes;
    }

    /** Announces a move to another work center. Someone who had no work center is placed in one, not moved. */
    public static function announceMove(Employee $employee, ?string $from, ?string $to): void
    {
        if ($from !== null && $to !== null && $to !== $from) {
            event(new EmployeeMoved($employee->tenant_id, $employee->id, $from, $to));
        }
    }

    /** Announces that the dates that count the person's years changed, right after the save that changed them. */
    public static function announceStartDate(Employee $employee): void
    {
        fwrite(STDERR, json_encode($employee->getChanges())."\n");
        if ($employee->wasChanged(['hired_on', 'seniority_on'])) {
            event(new EmployeeStartDateChanged($employee->tenant_id, $employee->id));
        }
    }
}
