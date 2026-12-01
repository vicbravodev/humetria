<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Modules\Organization\Actions\ChangePosition;
use App\Modules\Organization\Actions\CreateEmployee;
use App\Modules\Organization\Actions\ReactivateEmployee;
use App\Modules\Organization\Actions\SetManager;
use App\Modules\Organization\Contracts\Hires;
use App\Modules\Organization\Data\EmployeeData;
use App\Modules\Organization\Data\HireOutcome;
use App\Modules\Organization\Data\NewHireData;
use App\Modules\Organization\Data\PositionChangeData;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class ActionHires implements Hires
{
    public function __construct(
        private CreateEmployee $createEmployee,
        private ReactivateEmployee $reactivateEmployee,
        private ChangePosition $changePosition,
        private SetManager $setManager,
        private ManagerRules $managerRules,
        private WorkCenters $workCenters,
    ) {}

    public function hire(NewHireData $data): HireOutcome
    {
        $email = mb_strtolower(trim($data->email));

        if ($data->rehireEmployeeId !== null) {
            // The person it names, of this company only (the scope of the current one).
            $existing = Str::isUuid($data->rehireEmployeeId) ? Employee::query()->find($data->rehireEmployeeId) : null;

            if ($existing === null) {
                return new HireOutcome('unknown_employee', null);
            }

            if ($existing->deactivated_at === null) {
                return new HireOutcome('already_employed', $existing->id);
            }
        } else {
            // The email is unique in the company: at most one person, who works here or left.
            $existing = Employee::query()->where('email', $email)->first();

            if ($existing !== null && $existing->deactivated_at === null) {
                return new HireOutcome('email_taken', $existing->id);
            }
        }

        $gender = Gender::tryFrom($data->gender) ?? throw ValidationException::withMessages(['gender' => 'Elige el sexo de la persona: mujer, hombre u otro.']);

        if (! Str::isUuid($data->workCenterId) || $this->workCenters->findActive($data->workCenterId) === null) {
            throw ValidationException::withMessages(['workCenterId' => 'Elige un centro de trabajo de la lista.']);
        }

        $violation = $data->managerId === null ? null : $this->managerRules->violation($existing?->id, $data->managerId);

        if ($violation !== null) {
            throw ValidationException::withMessages(['managerId' => $violation]);
        }

        return $existing === null
            ? $this->hireNew($data, $email, $gender)
            : self::withSeat('rehired', fn (): string => $this->rehire($existing, $data, $gender));
    }

    private function hireNew(NewHireData $data, string $email, Gender $gender): HireOutcome
    {
        try {
            return self::withSeat('hired', fn (): string => $this->createEmployee->handle(self::employeeData($data, $email, $gender))->id);
        } catch (UniqueConstraintViolationException $duplicate) {
            // Someone added a person with this email after the lookup: theirs is the one that stays.
            $taken = str_contains($duplicate->getMessage(), 'employees_tenant_email_unique') ? Employee::query()->where('email', $email)->value('id') : null;

            if (! is_string($taken)) {
                throw $duplicate;
            }

            return new HireOutcome('email_taken', $taken);
        }
    }

    /** Who comes back keeps the gender their record has; RH's fills it only when it had none. */
    private function rehire(Employee $employee, NewHireData $data, Gender $gender): string
    {
        return DB::transaction(function () use ($employee, $data, $gender): string {
            // The new position first: their return is announced with the center they come back to.
            $this->changePosition->handle($employee, new PositionChangeData($employee->id, $data->jobTitle, $data->jobCategory, $data->jobLevel, $data->workCenterId, $data->area, $data->hiredOn));
            $this->reactivateEmployee->handle($employee);
            $employee->update(['hired_on' => $data->hiredOn, 'gender' => $employee->gender ?? $gender]);
            Placement::announceStartDate($employee);
            $this->setManager->handle($employee, $data->managerId);
            DB::afterCommit(fn () => Log::info('employee.rehired', ['employee_id' => $employee->id, 'hired_on' => $data->hiredOn->toDateString()]));

            return $employee->id;
        });
    }

    /** @param  Closure(): string  $hire */
    private static function withSeat(string $status, Closure $hire): HireOutcome
    {
        try {
            return new HireOutcome($status, $hire());
        } catch (ValidationException $full) {
            if (array_key_exists('seats', $full->errors())) {
                return new HireOutcome('no_seats', null);
            }

            throw $full;
        }
    }

    private static function employeeData(NewHireData $data, string $email, Gender $gender): EmployeeData
    {
        return new EmployeeData(
            name: $data->name,
            email: $email,
            mobile: $data->mobile,
            gender: $gender,
            workCenterId: $data->workCenterId,
            area: $data->area,
            jobTitle: $data->jobTitle,
            employeeNumber: null,
            jobCategory: $data->jobCategory,
            jobLevel: $data->jobLevel,
            hiredOn: $data->hiredOn,
            staffGroup: null,
            state: null,
            managerId: $data->managerId,
        );
    }
}
