<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Jobs\RequisitionRequested;
use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Support\RequisitionData;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * A manager asks for an opening: it waits for RH to approve or reject it, and whoever may approve requisitions is told by
 * email. Only a person RH marked as hiring manager asks (approving makes them the hiring manager of its vacancy, R15).
 */
final readonly class RequestRequisition
{
    public function __construct(private Companies $companies) {}

    public function handle(RequisitionData $data, string $requestedByEmployeeId): Requisition
    {
        if (! HiringManager::query()->where('employee_id', $requestedByEmployeeId)->exists()) {
            throw ValidationException::withMessages(['requisition' => 'Solo quien Recursos Humanos marcó como jefe que contrata pide plazas.']);
        }

        $requisition = Requisition::query()->create([
            ...$data->columns(),
            'tenant_id' => $this->companies->current()->id,
            'requested_by_employee_id' => $requestedByEmployeeId,
            'status' => RequisitionStatus::Pending,
        ]);
        RequisitionRequested::dispatch($requisition->tenant_id, $requisition->id);

        Log::info('recruitment.requisition_requested', ['requisition_id' => $requisition->id]);

        return $requisition;
    }
}
