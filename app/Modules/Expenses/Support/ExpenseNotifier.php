<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Jobs\ExpenseDecided;
use App\Modules\Expenses\Jobs\ExpenseOverdueAlert;
use App\Modules\Expenses\Jobs\ExpenseProofReminder;
use App\Modules\Expenses\Jobs\ExpenseToAccounting;
use App\Modules\Expenses\Jobs\ExpenseToApprove;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Data\MemberSummary;

/**
 * The emails of a request of the current company, by mail only. Each one is a job that waits for the request to be saved
 * for good, is tried again if the mail server fails, and reads the request when it runs: one that changed in between tells
 * nobody what is no longer true. Whoever has no email gets none. The addresses of the person's pages carry no credential.
 */
final readonly class ExpenseNotifier
{
    public function __construct(private Members $members, private Roster $roster) {}

    /**
     * Tells whoever the request now waits for, or the person when it was answered: the manager who has the step; accounting,
     * to release an advance or review a reimbursement; the person, when it was rejected, its money released, its receipts
     * all accepted (an advance: with what is left over to return) or an advance settled.
     */
    public function moved(ExpenseRequest $request): void
    {
        match ($request->status) {
            RequestStatus::AwaitingManager => $request->approver_employee_id === null ? null : ExpenseToApprove::dispatch($request->tenant_id, $request->id, $request->approver_employee_id),
            RequestStatus::AwaitingAccounting, RequestStatus::InReview => $this->toAccounting($request),
            RequestStatus::Rejected, RequestStatus::Released, RequestStatus::Approved => ExpenseDecided::dispatch($request->tenant_id, $request->id, $request->status),
            // A reimbursement paid tells nothing; an advance settled does, with what was returned or was missing.
            RequestStatus::Settled => $request->kind === RequestKind::Advance ? ExpenseDecided::dispatch($request->tenant_id, $request->id, $request->status) : null,
            default => null,
        };
    }

    /** Reminds the person that the proof of their advance is due soon. */
    public function proofDueSoon(ExpenseRequest $advance): void
    {
        ExpenseProofReminder::dispatch($advance->tenant_id, $advance->id, false);
    }

    /** Tells the person that their advance went past its day without its proof, and each person who approves as accounting. */
    public function overdue(ExpenseRequest $advance): void
    {
        ExpenseProofReminder::dispatch($advance->tenant_id, $advance->id, true);
        $requester = $this->roster->find($advance->employee_id);

        foreach (self::accountants($this->members->holding('approve-expenses-accounting'), $requester->email ?? null) as $member) {
            ExpenseOverdueAlert::dispatch($advance->tenant_id, $advance->id, $member->userId);
        }
    }

    /** Tells each person who approves as accounting that the person cancelled a given advance and owes what was not proven. */
    public function cancelledOwing(ExpenseRequest $advance): void
    {
        $this->toAccounting($advance);
    }

    /** One email to each person who approves as accounting: whoever answers first decides. */
    private function toAccounting(ExpenseRequest $request): void
    {
        $requester = $this->roster->find($request->employee_id);

        foreach (self::accountants($this->members->holding('approve-expenses-accounting'), $requester->email ?? null) as $member) {
            ExpenseToAccounting::dispatch($request->tenant_id, $request->id, $request->status, $member->userId);
        }
    }

    /**
     * Who is told that a request reached accounting: whoever approves as accounting, never the person who asked (the same
     * email, whatever its case), and the owner only when nobody else is left to decide (the owner holds the permission, but
     * steps in only when accounting cannot, diseño §5.4) — the owner who asked too, when nobody else is (final ruling #6).
     *
     * @param  list<MemberSummary>  $holders
     * @return list<MemberSummary>
     */
    public static function accountants(array $holders, ?string $requesterEmail): array
    {
        $own = mb_strtolower($requesterEmail ?? '');
        $asked = fn (MemberSummary $member): bool => $own !== '' && mb_strtolower($member->email) === $own;
        $others = array_values(array_filter($holders, fn (MemberSummary $member): bool => ! $asked($member)));
        $accounting = array_values(array_filter($others, fn (MemberSummary $member): bool => $member->role->key !== 'owner'));

        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $accounting !== [] => $accounting,
            $others !== [] => $others,
            // Nobody else: the owner who asked decides it (final ruling #6).
            default => array_values(array_filter($holders, fn (MemberSummary $member): bool => $member->role->key === 'owner')),
        };
    }
}
