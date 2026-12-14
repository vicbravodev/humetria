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
use App\Modules\Expenses\Support\UndoStep;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Accounting undoes that an advance was released (C-29): it waits for accounting again, nothing given, as long as nothing
 * else happened after: the person proved no expense yet and it is not overdue. The approval of accounting no longer counts.
 * The reason stays for accounting alone; the person is not told.
 */
final readonly class UndoRelease
{
    public function __construct(private AccountingStep $step, private UndoStep $undo) {}

    /**
     * @throws ModelNotFoundException<ExpenseRequest>
     * @throws AuthorizationException when whoever undoes may have asked for it
     * @throws ValidationException when the person already proved an expense, it is overdue, or the term ran out
     * @throws AlreadyDecided when it is not released, or its release was undone first
     */
    public function handle(string $requestId, Decider $by, string $reason): ExpenseRequest
    {
        [$request, $reversal] = DB::transaction(function () use ($requestId, $by, $reason): array {
            $request = $this->step->holdToUndo($requestId, $by, RequestStatus::Released);

            if ($request->overdue_at !== null || ExpenseLine::query()->where('request_id', $request->id)->where('phase', LinePhase::Actual)->exists()) {
                throw ValidationException::withMessages(['request' => 'La persona ya empezó a comprobar este anticipo: su entrega ya no se puede deshacer.']);
            }

            $approval = $this->undo->lastOfAccounting($request, ApprovalDecision::Approved) ?? throw new AlreadyDecided;
            $this->undo->within($approval->decided_at);
            $reversal = $this->undo->record($request, $by, ReversalKind::Release, $approval->decided_at, $reason, approval: $approval);
            $request->update([
                'status' => RequestStatus::AwaitingAccounting,
                'released_cents' => null,
                'released_at' => null,
                'proof_due_on' => null,
                'proof_reminded_at' => null,
                'step_started_on' => UndoStep::today(),
                'owner_alerted_at' => null,
            ]);

            return [$request, $reversal];
        });

        Log::info('expenses.decision_undone', $this->undo->logged($request, $reversal, $by));

        return $request;
    }
}
