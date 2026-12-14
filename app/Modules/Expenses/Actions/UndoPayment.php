<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\ReversalKind;
use App\Modules\Expenses\Enums\SettledBy;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\AccountingStep;
use App\Modules\Expenses\Support\UndoStep;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Accounting undoes that a reimbursement was paid (C-29): it is approved again, to be paid, within the term of the company.
 * The reason stays for accounting alone; the person is not told.
 */
final readonly class UndoPayment
{
    public function __construct(private AccountingStep $step, private UndoStep $undo) {}

    /**
     * @throws ModelNotFoundException<ExpenseRequest>
     * @throws AuthorizationException when whoever undoes may have asked for it
     * @throws ValidationException when it was not paid but settled otherwise, or the term ran out
     * @throws AlreadyDecided when it is not settled, or its payment was undone first
     */
    public function handle(string $requestId, Decider $by, string $reason): ExpenseRequest
    {
        [$request, $reversal] = DB::transaction(function () use ($requestId, $by, $reason): array {
            $request = $this->step->holdToUndo($requestId, $by, RequestStatus::Settled);

            if ($request->settled_by !== SettledBy::Paid || $request->settled_at === null) {
                throw ValidationException::withMessages(['request' => 'Solo se deshace el pago de un reembolso.']);
            }
            $this->undo->within($request->settled_at);
            $reversal = $this->undo->record($request, $by, ReversalKind::Payment, $request->settled_at, $reason);
            $request->update(['status' => RequestStatus::Approved, 'settled_at' => null, 'settled_by' => null, 'step_started_on' => UndoStep::today(), 'owner_alerted_at' => null]);

            return [$request, $reversal];
        });

        Log::info('expenses.decision_undone', $this->undo->logged($request, $reversal, $by));

        return $request;
    }
}
