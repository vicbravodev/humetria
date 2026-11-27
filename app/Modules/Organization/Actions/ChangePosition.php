<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Actions\RecordAudit;
use App\Modules\Organization\Data\PositionChangeData;
use App\Modules\Organization\Events\EmployeeMoved;
use App\Modules\Organization\Events\EmployeePositionChanged;
use App\Modules\Organization\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class ChangePosition
{
    /** What a move changes, which the audit trail keeps with its before and after. */
    private const array PLACEMENT = ['work_center_id', 'job_title', 'area_id', 'job_grade_id'];

    public function __construct(private FindOrCreateArea $findOrCreateArea, private FindOrCreateJobGrade $findOrCreateJobGrade, private RecordAudit $audit) {}

    /** The person's new position; a null field of the data leaves the current value. Name, contact and manager stay. */
    public function handle(Employee $employee, PositionChangeData $data): void
    {
        DB::transaction(function () use ($employee, $data): void {
            $from = $employee->work_center_id;
            $before = $employee->only(self::PLACEMENT);
            $employee->update([
                'job_title' => $data->jobTitle,
                'work_center_id' => $data->workCenterId ?? $from,
                'area_id' => $this->findOrCreateArea->handle($data->area)->id ?? $employee->area_id,
                'job_grade_id' => $this->findOrCreateJobGrade->handle($data->jobCategory, $data->jobLevel)->id ?? $employee->job_grade_id,
            ]);

            // Someone who had no work center is placed in one, not moved.
            if ($from !== null && $data->workCenterId !== null && $data->workCenterId !== $from) {
                event(new EmployeeMoved($employee->tenant_id, $employee->id, $from, $data->workCenterId));
            }

            event(new EmployeePositionChanged($employee->tenant_id, $employee->id));

            // Only the ids and the job title, never the person's name or contact; the date it takes effect has no column of its own.
            $changes = [];
            foreach ($employee->only(self::PLACEMENT) as $field => $after) {
                if ($after !== $before[$field]) {
                    $changes[$field] = ['before' => $before[$field], 'after' => $after];
                }
            }

            $effectiveOn = $data->effectiveOn->toDateString();
            $changed = array_keys($changes);
            sort($changed);
            $this->audit->handle('organization.position_changed', $employee, ['employee_id' => $employee->id, 'effective_on' => $effectiveOn, 'changes' => $changes]);
            DB::afterCommit(fn () => Log::info('organization.position_changed', ['employee_id' => $employee->id, 'changed' => $changed, 'effective_on' => $effectiveOn]));
        });
    }
}
