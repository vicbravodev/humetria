<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * RH marks a person as hiring manager: from then on they see «Contratación» in their portal (design §6.4). Only an active
 * person of the company, once. It goes to the audit trail by the person's id; the log never carries a name.
 */
final readonly class EnableHiringManager
{
    public function __construct(private Roster $roster, private Companies $companies, private RecordAudit $audit) {}

    public function handle(string $employeeId, int $by): HiringManager
    {
        $person = $this->roster->find($employeeId);

        if ($person === null || ! $person->active) {
            throw ValidationException::withMessages(['employee_id' => 'Elige a una persona activa de la empresa.']);
        }

        $manager = DB::transaction(function () use ($employeeId, $by): HiringManager {
            if (HiringManager::query()->where('employee_id', $employeeId)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['employee_id' => 'Esta persona ya tiene la marca.']);
            }

            $manager = HiringManager::query()->create(['tenant_id' => $this->companies->current()->id, 'employee_id' => $employeeId, 'enabled_by_user_id' => $by, 'enabled_at' => now()]);
            $this->audit->handle('recruitment.hiring_manager_enabled', $manager, ['employee_id' => $employeeId]);

            return $manager;
        });

        Log::info('recruitment.hiring_manager_enabled', ['employee_id' => $employeeId, 'by' => $by]);

        return $manager;
    }
}
