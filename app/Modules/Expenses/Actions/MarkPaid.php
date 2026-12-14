<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Actions\RecordAudit;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SettledBy;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\AccountingStep;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\ProofClosing;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Accounting, or the owner in its place, records that an approved reimbursement was paid (diseño §5.1): the platform moves
 * no money. It is settled, the audit trail keeps who did it, and the person is told.
 */
final readonly class MarkPaid
{
    public function __construct(private AccountingStep $step, private RecordAudit $audit, private ExpenseNotifier $notifier) {}

    /**
     * @throws ModelNotFoundException<ExpenseRequest>
     * @throws AuthorizationException when whoever decides asked for it
     * @throws ValidationException when it is an advance (one approved waits for its return)
     * @throws AlreadyDecided when it is not approved, or it was marked paid first
     */
    public function handle(string $requestId, Decider $by): ExpenseRequest
    {
        $request = DB::transaction(function () use ($requestId, $by): ExpenseRequest {
            $request = $this->step->hold($requestId, $by, RequestStatus::Approved);

            // An approved advance waits for what was left over to be returned (ConfirmReturn): it is never paid.
            if ($request->kind !== RequestKind::Reimbursement) {
                throw ValidationException::withMessages(['request' => 'Un anticipo no se paga: confirma su devolución.']);
            }
            $request->update(['status' => RequestStatus::Settled, 'settled_at' => now(), 'settled_by' => SettledBy::Paid]);
            $this->audit->handle($by->isOwner ? 'expenses.decided_by_owner' : 'expenses.marked_paid', $request, [
                'employee_id' => $request->employee_id,
                'kind' => $request->kind->value,
                'amount_cents' => $request->amount_cents,
                'paid_cents' => ProofClosing::toPay($request),
                ...($by->isOwner ? ['paid' => true, ...$this->step->own($request, $by)] : []),
            ]);

            return $request;
        });

        Log::info('expenses.marked_paid', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'amount_cents' => $request->amount_cents, 'paid_cents' => ProofClosing::toPay($request), 'by_user_id' => $by->userId, 'by_owner' => $by->isOwner]);
        $this->notifier->moved($request);

        return $request;
    }
}
