<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Actions\RecordAudit;
use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Members;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * The step of accounting on a whole advance (diseño §5.4): whoever approves as accounting, or the owner in its place, takes
 * it once, never what they asked for themself, and what they decided stays as a row of the request and in the audit trail
 * (the owner's as `expenses.decided_by_owner`). A reimbursement is never decided whole: its receipts are.
 */
final readonly class AccountingStep
{
    public function __construct(private Members $members, private Roster $roster, private RecordAudit $audit) {}

    /**
     * The advance, locked until the transaction ends, still waiting for accounting.
     *
     * @throws ModelNotFoundException<ExpenseRequest> when the company has no such request
     * @throws AuthorizationException when whoever decides has no account, or asked for it
     * @throws ValidationException when it is a reimbursement
     * @throws AlreadyDecided when someone decided it first, or it is not with accounting
     */
    public function take(string $requestId, Decider $by): ExpenseRequest
    {
        $found = $this->notOwn($requestId, $by);

        if ($found->kind === RequestKind::Reimbursement) {
            throw ValidationException::withMessages(['request' => 'Un reembolso no se rechaza completo: rechaza sus comprobantes uno por uno.']);
        }

        return $this->locked($requestId, RequestStatus::AwaitingAccounting);
    }

    /**
     * The request, locked until the transaction ends, still in one of `$statuses`: in review, for its receipts one by one;
     * approved, to be paid; released or in review, overdue.
     *
     * @throws ModelNotFoundException<ExpenseRequest> when the company has no such request
     * @throws AuthorizationException when whoever decides has no account, or asked for it
     * @throws AlreadyDecided when someone moved it on first
     */
    public function hold(string $requestId, Decider $by, RequestStatus ...$statuses): ExpenseRequest
    {
        $this->notOwn($requestId, $by);

        return $this->locked($requestId, ...$statuses);
    }

    /** Keeps what was decided: a row without level nor manager, and the audit trail, never with the reason. */
    public function record(ExpenseRequest $request, Decider $by, bool $released, ?string $reason = null): void
    {
        ExpenseApproval::query()->create([
            'tenant_id' => $request->tenant_id,
            'request_id' => $request->id,
            'decided_by_user_id' => $by->userId,
            'decision' => $released ? ApprovalDecision::Approved : ApprovalDecision::Rejected,
            'reason' => $reason,
            'decided_at' => now(),
        ]);

        $metadata = ['employee_id' => $request->employee_id, 'kind' => $request->kind->value, 'amount_cents' => $request->amount_cents];
        $by->isOwner
            ? $this->audit->handle('expenses.decided_by_owner', $request, [...$metadata, 'released' => $released])
            : $this->audit->handle($released ? 'expenses.advance_released' : 'expenses.advance_rejected', $request, $metadata);
    }

    /** Whether the user is the person who asked: the same email, whatever its case. */
    public function askedBy(int $userId, string $employeeId): bool
    {
        $email = $this->members->find($userId)->email ?? null;

        return $email !== null && in_array($employeeId, $this->roster->idsByEmail($email), true);
    }

    /** @throws AlreadyDecided when it is no longer in one of `$statuses` once it is ours */
    private function locked(string $requestId, RequestStatus ...$statuses): ExpenseRequest
    {
        RequestLock::of($requestId);
        $request = ExpenseRequest::query()->lockForUpdate()->findOrFail($requestId);

        if (! in_array($request->status, $statuses, true)) {
            throw new AlreadyDecided;
        }

        return $request;
    }

    /**
     * @throws ModelNotFoundException<ExpenseRequest> when the company has no such request
     * @throws AuthorizationException when whoever decides has no account, or asked for it
     */
    private function notOwn(string $requestId, Decider $by): ExpenseRequest
    {
        $found = ExpenseRequest::query()->findOrFail($requestId, ['id', 'employee_id', 'kind']);

        if ($by->userId === null || $this->askedBy($by->userId, $found->employee_id)) {
            throw new AuthorizationException;
        }

        return $found;
    }
}
