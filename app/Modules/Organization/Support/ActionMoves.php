<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Modules\Organization\Actions\ChangePosition;
use App\Modules\Organization\Actions\SetManager;
use App\Modules\Organization\Contracts\Moves;
use App\Modules\Organization\Data\PositionChangeData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class ActionMoves implements Moves
{
    public function __construct(private ChangePosition $changePosition, private SetManager $setManager, private ManagerRules $managerRules, private WorkCenters $workCenters) {}

    public function move(PositionChangeData $data): void
    {
        $employee = Str::isUuid($data->employeeId) ? Employee::query()->find($data->employeeId) : null;

        if ($employee === null || $employee->deactivated_at !== null) {
            throw ValidationException::withMessages(['employeeId' => 'Esa persona no trabaja en la empresa.']);
        }

        if ($data->workCenterId !== null && (! Str::isUuid($data->workCenterId) || $this->workCenters->findActive($data->workCenterId) === null)) {
            throw ValidationException::withMessages(['workCenterId' => 'Elige un centro de trabajo de la lista.']);
        }

        $violation = $data->managerId === null ? null : $this->managerRules->violation($employee->id, $data->managerId);

        if ($violation !== null) {
            throw ValidationException::withMessages(['managerId' => $violation]);
        }

        DB::transaction(function () use ($employee, $data): void {
            $this->changePosition->handle($employee, $data);

            if ($data->managerId !== null) {
                $this->setManager->handle($employee, $data->managerId);
            }
        });
    }
}
