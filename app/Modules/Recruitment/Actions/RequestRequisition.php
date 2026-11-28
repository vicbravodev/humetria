<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Support\RequisitionData;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Support\Facades\Log;

/** A manager asks for an opening: it waits for RH to approve or reject it. */
final readonly class RequestRequisition
{
    public function __construct(private Companies $companies) {}

    public function handle(RequisitionData $data, string $requestedByEmployeeId): Requisition
    {
        $requisition = Requisition::query()->create([
            ...$data->columns(),
            'tenant_id' => $this->companies->current()->id,
            'requested_by_employee_id' => $requestedByEmployeeId,
            'status' => RequisitionStatus::Pending,
        ]);

        Log::info('recruitment.requisition_requested', ['requisition_id' => $requisition->id]);

        return $requisition;
    }
}
