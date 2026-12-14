<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Actions\RecordAudit;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Data\MemberSummary;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * The step of accounting on a whole advance (diseño §5.4): whoever approves as accounting, or the owner in its place, takes
 * it once, never what they asked for themself (save the owner with nobody else approving as accounting, final ruling #6),
 * and only once the roster tells them apart from whoever asked: an active person of the company has their email (money A4),
 * and what they decided stays as a row of the request and in the audit trail (the owner's as `expenses.decided_by_owner`,
 * with `own` when it was theirs). A reimbursement is never decided whole: its receipts are.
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

    /**
     * The request, locked until the transaction ends, still in one of `$statuses`, for accounting to undo one of its decisions
     * (C-29): never of what the user may have asked for, not even the owner alone, since nobody undoes what is theirs.
     *
     * @throws ModelNotFoundException<ExpenseRequest> when the company has no such request
     * @throws AuthorizationException when whoever undoes has no account, or may have asked for it
     * @throws AlreadyDecided when someone moved it on first
     */
    public function holdToUndo(string $requestId, Decider $by, RequestStatus ...$statuses): ExpenseRequest
    {
        $found = ExpenseRequest::query()->findOrFail($requestId, ['id', 'employee_id']);

        if ($by->userId === null || $this->askedBy($by->userId, $found->employee_id)) {
            throw new AuthorizationException;
        }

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

        // What was approved, and of a release what was given of it (accounting may give less).
        $metadata = ['employee_id' => $request->employee_id, 'kind' => $request->kind->value, 'amount_cents' => $request->amount_cents, ...($released ? ['released_cents' => $request->released_cents] : [])];
        $by->isOwner
            ? $this->audit->handle('expenses.decided_by_owner', $request, [...$metadata, 'released' => $released, ...$this->own($request, $by)])
            : $this->audit->handle($released ? 'expenses.advance_released' : 'expenses.advance_rejected', $request, $metadata);
    }

    /**
     * Whether the user may be the person who asked (money A4): their email, whatever its case, is the asker's; or the roster
     * cannot tell them apart, since no active person of the company has it, and so it fails closed.
     */
    public function askedBy(int $userId, string $employeeId): bool
    {
        $own = $this->ownIds($userId);

        return $own === [] || in_array($employeeId, $own, true);
    }

    /**
     * The active people of the company with the user's email: at most one (employees_tenant_email_unique).
     *
     * @return list<string>
     */
    public function ownIds(int $userId): array
    {
        return $this->roster->idsByEmail($this->members->find($userId)->email ?? '');
    }

    /**
     * Whether the user may decide this request at accounting: anyone who did not ask for it, and the owner who did when
     * nobody else approves as accounting (final ruling #6).
     */
    public function mayDecide(int $userId, string $employeeId): bool
    {
        return ! $this->askedBy($userId, $employeeId) || $this->ownerAlone($userId);
    }

    /**
     * What the audit trail adds when the owner decided what they asked for themself.
     *
     * @return array{own?: true}
     */
    public function own(ExpenseRequest $request, Decider $by): array
    {
        return $by->isOwner && $by->userId !== null && in_array($request->employee_id, $this->ownIds($by->userId), true) ? ['own' => true] : [];
    }

    /**
     * The owner, with nobody else who may decide as accounting: whoever else holds it has another email and the roster tells
     * them apart; one it cannot decides nothing, so the owner decides in their place and the company is never stuck (A4).
     */
    public function ownerAlone(int $userId): bool
    {
        $member = $this->members->find($userId);
        $email = mb_strtolower($member->email ?? '');

        return $member?->role->key === 'owner'
            && ! array_any($this->members->holding('approve-expenses-accounting'), fn (MemberSummary $holder): bool => mb_strtolower($holder->email) !== $email && $this->roster->idsByEmail($holder->email) !== []);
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

        if ($by->userId === null || ! $this->mayDecide($by->userId, $found->employee_id)) {
            throw new AuthorizationException;
        }

        return $found;
    }
}
