<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Contracts\CurrentTenant;

/** Whether a person may ask for expenses: the company has Gastos and it is on in the person's work center (diseño §5.7). */
final readonly class CenterAccess
{
    public function __construct(private Roster $roster, private CompanyModules $modules, private CurrentTenant $tenant) {}

    public function enabledFor(string $employeeId): bool
    {
        $person = $this->roster->find($employeeId);

        return $person !== null
            && $this->modules->enabled($this->tenant->id(), 'expenses')
            && ExpenseCenter::query()->where('work_center_id', $person->workCenterId)->exists();
    }
}
