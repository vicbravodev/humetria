<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Jobs\ExpenseDecided;
use App\Modules\Expenses\Jobs\ExpenseDraftsOnLeave;
use App\Modules\Expenses\Jobs\ExpenseDraftsPruneWarning;
use App\Modules\Expenses\Jobs\ExpenseOverdueAlert;
use App\Modules\Expenses\Jobs\ExpenseProofReminder;
use App\Modules\Expenses\Jobs\ExpenseToAccounting;
use App\Modules\Expenses\Jobs\ExpenseToApprove;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Data\MemberSummary;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Carbon\CarbonImmutable;

/**
 * The notices of a request of the current company: by mail, and to the person and their manager also by WhatsApp when the
 * company reaches them there (accounting and the owner, by mail only). Each one is a job that waits for the request to be
 * saved for good, is tried again if the mail server fails, and reads the request when it runs: one that changed in between
 * tells nobody what is no longer true. The addresses of the person's pages carry no credential.
 */
final readonly class ExpenseNotifier
{
    public function __construct(private Members $members, private Roster $roster) {}

    /**
     * Tells whoever the request now waits for, or the person when it was answered: the manager who has the step; accounting,
     * to release an advance or review a reimbursement; the person, when it was rejected, its money released, its receipts
     * all accepted (an advance: with what is left over to return), a reimbursement paid or an advance settled. Moved `$overnight` by the nightly
     * routine, the manager is told at 8 in the morning; accounting by mail at once, as always.
     */
    public function moved(ExpenseRequest $request, bool $overnight = false): void
    {
        match ($request->status) {
            RequestStatus::AwaitingManager => $request->approver_employee_id === null ? null : ExpenseToApprove::dispatch($request->tenant_id, $request->id, $request->approver_employee_id)->delay($overnight ? self::morning() : null),
            RequestStatus::AwaitingAccounting, RequestStatus::InReview => $this->toAccounting($request),
            RequestStatus::Rejected, RequestStatus::Released, RequestStatus::Approved, RequestStatus::Settled => ExpenseDecided::dispatch($request->tenant_id, $request->id, $request->status),
            default => null,
        };
    }

    /** Reminds the person that the proof of their advance is due soon: from the nightly routine, at 8 in the morning. */
    public function proofDueSoon(ExpenseRequest $advance): void
    {
        ExpenseProofReminder::dispatch($advance->tenant_id, $advance->id, false)->delay(self::morning());
    }

    /**
     * Warns the person that the expenses they keep unchanged go in 7 days: from the nightly cleanup, at 8 in the morning.
     */
    public function draftsToPrune(string $tenantId, string $employeeId): void
    {
        ExpenseDraftsPruneWarning::dispatch($tenantId, $employeeId)->delay(self::morning());
    }

    /**
     * Tells HR and accounting, by mail at once, that a person left with expenses kept to ask for later: from the nightly
     * cleanup, one email to each (P4).
     */
    public function draftsOnLeave(string $tenantId, string $employeeId): void
    {
        foreach ($this->toldOfLeave($this->roster->find($employeeId)?->email) as $member) {
            ExpenseDraftsOnLeave::dispatch($tenantId, $employeeId, $member->userId);
        }
    }

    /**
     * Who is told that a person left with expenses kept to ask for later (plan «Por enviar», §5, P4): whoever manages the
     * organization (HR, who deactivates people, and the owner) and whoever is told that a request reached accounting; each
     * once, and never the person who left (the same email, whatever its case).
     *
     * @return list<MemberSummary>
     */
    public function toldOfLeave(?string $email): array
    {
        $own = mb_strtolower($email ?? '');
        $told = [];

        foreach ([...$this->members->holding('manage-organization'), ...self::accountants($this->members->holding('approve-expenses-accounting'), $email)] as $member) {
            if ($own === '' || mb_strtolower($member->email) !== $own) {
                $told[$member->userId] = $member;
            }
        }

        return array_values($told);
    }

    /**
     * Tells the person that their advance went past its day without its proof, at 8 in the morning (the nightly routine
     * finds it), and each person who approves as accounting, by mail at once.
     */
    public function overdue(ExpenseRequest $advance): void
    {
        ExpenseProofReminder::dispatch($advance->tenant_id, $advance->id, true)->delay(self::morning());
        $requester = $this->roster->find($advance->employee_id);

        foreach (self::accountants($this->members->holding('approve-expenses-accounting'), $requester->email ?? null) as $member) {
            ExpenseOverdueAlert::dispatch($advance->tenant_id, $advance->id, $member->userId);
        }
    }

    /**
     * Tells each person who approves as accounting that the person cancelled a given advance and owes what was not proven,
     * and the person what they owe.
     */
    public function cancelledOwing(ExpenseRequest $advance): void
    {
        $this->toAccounting($advance);
        ExpenseDecided::dispatch($advance->tenant_id, $advance->id, RequestStatus::Approved, true);
    }

    /** Nobody gets a WhatsApp at midnight: what the nightly routine finds waits until 8 in the morning. */
    private static function morning(): ?CarbonImmutable
    {
        return PortalNotice::morning(config()->string('app.display_timezone'));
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
