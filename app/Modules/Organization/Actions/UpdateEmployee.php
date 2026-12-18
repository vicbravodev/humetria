<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Actions\RecordAudit;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\EmployeeData;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Support\EmployeeAttributes;
use App\Modules\Organization\Support\Placement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class UpdateEmployee
{
    public function __construct(private FindOrCreateArea $findOrCreateArea, private FindOrCreateJobGrade $findOrCreateJobGrade, private SetManager $setManager, private IdentityDocuments $identity, private RecordAudit $audit) {}

    public function handle(Employee $employee, EmployeeData $data): Employee
    {
        return DB::transaction(function () use ($employee, $data): Employee {
            $from = $employee->work_center_id;
            $before = Placement::snapshot($employee);
            $employee->update([
                ...EmployeeAttributes::from($data, $this->findOrCreateArea->handle($data->area)),
                ...EmployeeAttributes::payScale($data, $this->findOrCreateJobGrade->handle($data->jobCategory, $data->jobLevel)),
            ]);

            Placement::announceMove($employee, $from, $data->workCenterId);
            Placement::announceStartDate($employee);

            // sort() also renumbers the keys, so the list stays a list once updated_at is taken out.
            $changed = array_diff(array_keys($employee->getChanges()), ['updated_at']);
            sort($changed);

            if ($changed !== []) {
                // Only the names of the fields: a person's data stays out of logs.
                Log::info('employee.updated', ['employee_id' => $employee->id, 'changed' => $changed]);
            }

            $changes = Placement::diff($before, $employee);

            if ($changes !== []) {
                $this->audit->handle('employee.updated', $employee, ['employee_id' => $employee->id, 'changes' => $changes]);
            }

            // Encrypted with its hash, with its own log (Disposiciones de la STPS, Cuarta III); none leaves the one on file.
            if ($data->curp !== null) {
                $this->identity->record($employee->id, new IdentityDocumentsData($data->curp, null, null));
            }

            // Last: it saves on its own, with its own log and audit entry.
            $this->setManager->handle($employee, $data->managerId);

            return $employee;
        });
    }
}
