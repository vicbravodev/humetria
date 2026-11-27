<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use Illuminate\Support\Facades\Log;

/**
 * Closes the review of a request once accounting accepted every receipt of what was spent (diseño §5.4): a reimbursement is
 * approved, to be paid. The caller holds the request locked: of two that accept its last receipts, only one closes it.
 */
final readonly class ProofClosing
{
    public function __construct(private ExpenseNotifier $notifier) {}

    public function closeIfDone(ExpenseRequest $request): void
    {
        $statuses = ExpenseLine::query()->where('request_id', $request->id)->where('phase', LinePhase::Actual)->pluck('status');

        if ($request->status !== RequestStatus::InReview || $statuses->isEmpty() || $statuses->contains(fn (LineStatus $status): bool => $status !== LineStatus::Accepted)) {
            return;
        }

        if ($request->kind === RequestKind::Reimbursement) {
            $request->update(['status' => RequestStatus::Approved]);
            Log::info('expenses.reimbursement_approved', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'amount_cents' => $request->amount_cents]);
            $this->notifier->moved($request);
        }
    }
}
