<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Actions\RecordAudit;
use App\Modules\Organization\Actions\CreateEmployee;
use App\Modules\Organization\Data\EmployeeData;
use App\Modules\Organization\Data\SignupApproval;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * The one way a signup request becomes an employee, alone or in a batch, inside the caller's transaction with the request
 * locked: never into a center no longer in use, never someone the company has by that email, even one who left.
 */
final readonly class SignupApprover
{
    public const string TAKEN = 'Ya hay alguien en Empleados con el correo de esta solicitud. Si es la misma persona, rechaza esta solicitud.';

    public function __construct(private CreateEmployee $create, private WorkCenters $workCenters, private RecordAudit $audit) {}

    /**
     * What stops the approval, keyed by the field that says it; null when nothing does. Locks the center.
     *
     * @return array<string, string>|null
     */
    public function problem(SignupRequest $signup): ?array
    {
        return match (true) {
            $this->workCenters->lockActive($signup->work_center_id) === null => ['request' => 'El centro de trabajo de esta solicitud ya no está en uso.'],
            $signup->email !== null && Employee::query()->where('email', $signup->email)->exists() => ['email' => self::TAKEN],
            default => null,
        };
    }

    /**
     * @param  int  $by  the RH user who approves.
     *
     * @throws ValidationException when something stops it (see problem()), or the plan has no seat left.
     */
    public function approve(SignupRequest $signup, SignupApproval $data, int $by): Employee
    {
        $problem = $this->problem($signup);

        if ($problem !== null) {
            throw ValidationException::withMessages($problem);
        }

        $employee = $this->create->handle(new EmployeeData(
            name: $signup->name,
            email: $signup->email,
            mobile: $signup->mobile,
            gender: $data->gender,
            workCenterId: $signup->work_center_id,
            area: $data->area,
            jobTitle: $data->jobTitle,
            employeeNumber: $data->employeeNumber,
            jobCategory: null,
            jobLevel: null,
            hiredOn: $data->hiredOn,
            staffGroup: null,
            state: null,
            managerId: $data->managerId,
        ));

        $signup->update(['status' => SignupRequestStatus::Approved, 'decided_by_user_id' => $by, 'decided_at' => CarbonImmutable::now(), 'employee_id' => $employee->id]);
        $this->audit->handle('signup_request.approved', $signup, ['work_center_id' => $signup->work_center_id, 'employee_id' => $employee->id]);

        return $employee;
    }
}
