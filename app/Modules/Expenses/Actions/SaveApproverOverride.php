<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Models\ExpenseApproverOverride;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Who approves the expenses of one person first when the org chart does not say it (diseño §5.4), or, with no approver,
 * back to the org chart. Both are people of the company, the approver active, and never the person themself.
 */
final readonly class SaveApproverOverride
{
    public function __construct(private CurrentTenant $tenant, private Roster $roster) {}

    /**
     * @throws ValidationException
     */
    public function handle(string $employeeId, ?string $approverId): void
    {
        if ($this->roster->find($employeeId) === null) {
            throw ValidationException::withMessages(['employee_id' => 'Elige a una persona de la empresa.']);
        }

        if ($approverId === null) {
            ExpenseApproverOverride::query()->where('employee_id', $employeeId)->delete();
            Log::info('expenses.approver_removed', ['employee_id' => $employeeId]);

            return;
        }

        $error = match (true) { // @pest-mutate-ignore: TrueToFalse
            $approverId === $employeeId => 'Nadie aprueba sus propios gastos: elige a otra persona.',
            $this->roster->find($approverId)?->active !== true => 'Elige a una persona activa de la empresa.',
            default => null,
        };

        if ($error !== null) {
            throw ValidationException::withMessages(['approver_id' => $error]);
        }

        ExpenseApproverOverride::query()->updateOrCreate(
            ['employee_id' => $employeeId],
            ['tenant_id' => $this->tenant->id(), 'approver_employee_id' => $approverId],
        );
        Log::info('expenses.approver_saved', ['employee_id' => $employeeId, 'approver_id' => $approverId]);
    }
}
