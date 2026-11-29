<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Organization\Data\NewcomerEntry;
use App\Modules\Organization\Models\Employee;
use Illuminate\Support\Str;

/** The people of the current company for Ingreso, each lookup one query; incomplete ones included. */
final readonly class CompanyNewcomers implements Newcomers
{
    private const array COLUMNS = ['id', 'name', 'email', 'job_title', 'work_center_id', 'hired_on', 'deactivated_at', 'terminated_on'];

    public function find(string $employeeId): ?NewcomerEntry
    {
        $employee = Str::isUuid($employeeId) ? Employee::query()->find($employeeId, self::COLUMNS) : null;

        return $employee === null ? null : self::entry($employee);
    }

    public function findMany(array $employeeIds): array
    {
        return Employee::query()->among('employees.id', $employeeIds)->get(self::COLUMNS)->mapWithKeys(fn (Employee $employee): array => [$employee->id => self::entry($employee)])->all();
    }

    public function matchingIds(string $search): array
    {
        return array_values(Employee::query()->matching(['name', 'employee_number'], $search)->orderBy('id')->get(['id'])->map(fn (Employee $employee): string => $employee->id)->all());
    }

    public function active(string $search, int $limit): array
    {
        return array_values(Employee::query()->whereNull('deactivated_at')->matching(['name', 'employee_number'], $search)
            ->orderBy('name')->orderBy('id')->limit($limit)->get(self::COLUMNS)->map(self::entry(...))->all());
    }

    private static function entry(Employee $employee): NewcomerEntry
    {
        return new NewcomerEntry($employee->id, $employee->name, $employee->email, $employee->job_title, $employee->work_center_id, $employee->hired_on, $employee->deactivated_at === null, $employee->terminated_on);
    }
}
