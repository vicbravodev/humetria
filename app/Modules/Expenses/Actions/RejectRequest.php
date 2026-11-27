<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\AccountingStep;
use App\Modules\Expenses\Support\Decider;
use App\Modules\Expenses\Support\ExpenseNotifier;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Accounting, or the owner in its place, rejects a whole advance instead of releasing it, with a reason the person reads
 * and the logs never. A reimbursement is never rejected whole (Victor): its receipts are, and it stays alive.
 */
final readonly class RejectRequest
{
    public function __construct(private AccountingStep $step, private ExpenseNotifier $notifier) {}

    /**
     * @throws ModelNotFoundException<ExpenseRequest>
     * @throws AuthorizationException when whoever decides asked for it
     * @throws ValidationException a rejection without its reason, or of a reimbursement
     * @throws AlreadyDecided
     */
    public function handle(string $requestId, Decider $by, ?string $reason): ExpenseRequest
    {
        $reason = trim($reason ?? '');

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'Explica el motivo del rechazo, entre 5 y 500 caracteres.']);
        }

        $request = DB::transaction(function () use ($requestId, $by, $reason): ExpenseRequest {
            $request = $this->step->take($requestId, $by);
            $request->update(['status' => RequestStatus::Rejected]);
            ExpenseLine::voidOf($request->id);
            $this->step->record($request, $by, false, $reason);

            return $request;
        });

        Log::info('expenses.advance_rejected', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'by_user_id' => $by->userId, 'by_owner' => $by->isOwner]);
        $this->notifier->moved($request);

        return $request;
    }
}
