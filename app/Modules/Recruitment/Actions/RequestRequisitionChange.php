<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Jobs\RequisitionDecided;
use App\Modules\Recruitment\Models\Requisition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Pedir un cambio al jefe» (ruling R16): RH sends a waiting requisition back with what to change. It is not an answer:
 * nothing goes to `requisition_approvals`; the manager reads the note in their portal, edits it and sends it again
 * (ResubmitRequisition). The manager is told by email; the audit trail records the request and the note stays on the
 * requisition, never in logs.
 */
final readonly class RequestRequisitionChange
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(Requisition $requisition, string $note, int $by): void
    {
        $note = trim($note);

        if ($note === '') {
            throw ValidationException::withMessages(['note' => 'Escribe qué debe cambiar: quien la pidió lo verá.']);
        }

        DB::transaction(function () use ($requisition, $note): void {
            $locked = Requisition::query()->lockForUpdate()->findOrFail($requisition->id);

            if ($locked->status !== RequisitionStatus::Pending) {
                throw ValidationException::withMessages(['requisition' => 'Esta requisición ya no espera respuesta.']);
            }

            $locked->update(['status' => RequisitionStatus::ChangesRequested, 'change_note' => $note]);
            $this->audit->handle('recruitment.requisition_changes_requested', $locked);
            RequisitionDecided::dispatch($locked->tenant_id, $locked->id);
        });

        Log::info('recruitment.requisition_changes_requested', ['requisition_id' => $requisition->id, 'by' => $by]);
        $requisition->refresh();
    }
}
