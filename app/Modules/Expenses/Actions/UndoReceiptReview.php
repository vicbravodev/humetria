<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\ReversalKind;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Support\AccountingStep;
use App\Modules\Expenses\Support\UndoStep;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Accounting undoes the review of a receipt (C-29): accepted or rejected, it is to be reviewed again, while the request is not
 * paid and the advance not closed. A request approved (to be paid, or waiting for a return) goes back to review; an advance
 * proven to the cent reopens, unless it has a reimbursement of what was missing. One the person cancelled never does. Nothing
 * closes it again here: accounting reviews the receipt anew. The reason stays for accounting alone; the person is not told.
 */
final readonly class UndoReceiptReview
{
    public function __construct(private AccountingStep $step, private UndoStep $undo) {}

    /**
     * @throws ModelNotFoundException<ExpenseLine> when the company has no such receipt
     * @throws AuthorizationException when whoever undoes may have asked for it
     * @throws ValidationException when the request was paid or closed, or the term ran out
     * @throws AlreadyDecided when the receipt is not decided (its review was undone first, or the person replaced it)
     */
    public function handle(string $lineId, Decider $by, string $reason): ExpenseLine
    {
        $requestId = ExpenseLine::query()->where('phase', LinePhase::Actual)->findOrFail($lineId, ['request_id'])->request_id;

        [$request, $line, $reversal] = DB::transaction(function () use ($requestId, $lineId, $by, $reason): array {
            $request = $this->step->holdToUndo($requestId, $by, RequestStatus::InReview, RequestStatus::Approved, RequestStatus::Settled);
            $line = ExpenseLine::query()->findOrFail($lineId);

            if (! in_array($line->status, [LineStatus::Accepted, LineStatus::Rejected], true) || $line->reviewed_at === null) {
                throw new AlreadyDecided;
            }

            $closed = UndoStep::closed($request);

            if ($closed !== null) {
                throw ValidationException::withMessages(['request' => $closed]);
            }

            $this->undo->within($line->reviewed_at);
            $reversal = $this->undo->record($request, $by, ReversalKind::Receipt, $line->reviewed_at, $reason, $line);
            $line->update(['status' => LineStatus::Pending, 'accepted_cents' => null, 'rejection_reason' => null, 'reviewed_at' => null]);

            if ($request->status !== RequestStatus::InReview) {
                $request->update(['status' => RequestStatus::InReview, 'settled_at' => null, 'settled_by' => null, 'returned_cents' => null, 'step_started_on' => UndoStep::today(), 'owner_alerted_at' => null]);
            }

            return [$request, $line, $reversal];
        });

        Log::info('expenses.decision_undone', $this->undo->logged($request, $reversal, $by));

        return $line;
    }
}
