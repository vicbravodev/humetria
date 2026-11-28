<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Jobs\RequisitionRequested;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Support\RequisitionData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The manager sends again, edited, a requisition RH sent back with what to change (ruling R16): it waits for RH once more,
 * without the note, and whoever approves requisitions is told again. Its five-day reminder still counts from when it was
 * first asked for, and is sent once. Only one that waits for that change.
 */
final readonly class ResubmitRequisition
{
    public function handle(Requisition $requisition, RequisitionData $data): void
    {
        DB::transaction(function () use ($requisition, $data): void {
            $locked = Requisition::query()->lockForUpdate()->findOrFail($requisition->id);

            if ($locked->status !== RequisitionStatus::ChangesRequested) {
                throw ValidationException::withMessages(['requisition' => 'Esta requisición ya no espera un cambio.']);
            }

            $locked->update([...$data->columns(), 'status' => RequisitionStatus::Pending, 'change_note' => null]);
            RequisitionRequested::dispatch($locked->tenant_id, $locked->id);
        });

        Log::info('recruitment.requisition_resubmitted', ['requisition_id' => $requisition->id]);
        $requisition->refresh();
    }
}
