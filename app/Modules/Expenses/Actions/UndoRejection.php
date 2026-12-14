<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\ReversalKind;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\AccountingStep;
use App\Modules\Expenses\Support\OpenAdvances;
use App\Modules\Expenses\Support\UndoStep;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Accounting undoes its rejection of a whole advance (C-29): it waits for accounting again, with what was asked for ahead
 * back in it, unless the rule of the company blocks a second open advance and the person has another. A rejection of a
 * manager is never undone. The approval of accounting no longer counts. The reason stays for accounting alone; the person is
 * not told.
 */
final readonly class UndoRejection
{
    public function __construct(private AccountingStep $step, private UndoStep $undo) {}

    /**
     * @throws ModelNotFoundException<ExpenseRequest>
     * @throws AuthorizationException when whoever undoes may have asked for it
     * @throws ValidationException when a manager rejected it, the person has another open advance where that is blocked, or the term ran out
     * @throws AlreadyDecided when it is not rejected, or its rejection was undone first
     */
    public function handle(string $requestId, Decider $by, string $reason): ExpenseRequest
    {
        [$request, $reversal] = DB::transaction(function () use ($requestId, $by, $reason): array {
            $request = $this->step->holdToUndo($requestId, $by, RequestStatus::Rejected);
            $approval = $this->undo->lastOfAccounting($request, ApprovalDecision::Rejected);

            if ($approval === null) {
                throw ValidationException::withMessages(['request' => 'Solo se deshace un rechazo de contabilidad.']);
            }

            if (OpenAdvances::block($request->employee_id)) {
                throw ValidationException::withMessages(['request' => 'La persona ya tiene otro anticipo abierto: este rechazo ya no se puede deshacer.']);
            }

            $this->undo->within($approval->decided_at);
            $reversal = $this->undo->record($request, $by, ReversalKind::Rejection, $approval->decided_at, $reason, approval: $approval);
            $request->update(['status' => RequestStatus::AwaitingAccounting, 'step_started_on' => UndoStep::today(), 'owner_alerted_at' => null]);
            // What was asked for ahead holds no invoice: nothing another line could have taken since.
            ExpenseLine::query()->where('request_id', $request->id)->where('phase', LinePhase::Estimate)->update(['voided_at' => null]);

            return [$request, $reversal];
        });

        Log::info('expenses.decision_undone', $this->undo->logged($request, $reversal, $by));

        return $request;
    }
}
