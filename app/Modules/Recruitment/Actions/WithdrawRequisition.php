<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Models\Requisition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Whoever asked takes a requisition back, only while it waits for RH or for the change RH asked for: one RH already
 * answered stays as it was answered.
 */
final readonly class WithdrawRequisition
{
    public function handle(Requisition $requisition): void
    {
        DB::transaction(function () use ($requisition): void {
            $locked = Requisition::query()->lockForUpdate()->findOrFail($requisition->id);

            if (! in_array($locked->status, [RequisitionStatus::Pending, RequisitionStatus::ChangesRequested], true)) {
                throw ValidationException::withMessages(['requisition' => 'Esta requisición ya no espera respuesta.']);
            }

            $locked->update(['status' => RequisitionStatus::Withdrawn, 'change_note' => null]);
        });

        Log::info('recruitment.requisition_withdrawn', ['requisition_id' => $requisition->id]);
    }
}
