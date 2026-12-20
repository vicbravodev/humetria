<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\EmployeeData;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Events\EmployeeCreated;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Support\EmployeeAttributes;
use App\Modules\Tenancy\Contracts\CompanyLimits;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final readonly class CreateEmployee
{
    public function __construct(private CurrentTenant $currentTenant, private FindOrCreateArea $findOrCreateArea, private FindOrCreateJobGrade $findOrCreateJobGrade, private SetManager $setManager, private IdentityDocuments $identity, private CompanyLimits $limits) {}

    /**
     * @throws ValidationException when the plan has no seat left.
     */
    public function handle(EmployeeData $data): Employee
    {
        return DB::transaction(function () use ($data): Employee {
            // The seat is taken in the same transaction as the person: two requests for the last one cannot both pass.
            $this->limits->reserve(CompanyLimits::SEATS, 1, 'seats');

            $employee = new Employee([
                'tenant_id' => $this->currentTenant->id(),
                ...EmployeeAttributes::from($data, $this->findOrCreateArea->handle($data->area)),
                ...EmployeeAttributes::payScale($data, $this->findOrCreateJobGrade->handle($data->jobCategory, $data->jobLevel)),
            ]);

            // The id is not fillable: only the code chooses it, never a request.
            if ($data->id !== null) {
                $employee->id = $data->id;
            }

            $employee->save();

            // Only the id: a person's name and contact data stay out of logs.
            Log::info('employee.created', ['employee_id' => $employee->id]);

            // Encrypted with its hash, with its own log (Disposiciones de la STPS, Cuarta III).
            if ($data->curp !== null) {
                $this->identity->record($employee->id, new IdentityDocumentsData($data->curp, null, null));
            }

            // Apart from the rest, so the manager is in the audit trail from the first day.
            $this->setManager->handle($employee, $data->managerId);

            // A union's people have no work center, which the evaluations need to count them.
            if ($data->workCenterId !== null) {
                event(new EmployeeCreated($employee->tenant_id, $employee->id, $data->workCenterId));
            }

            return $employee;
        });
    }
}
