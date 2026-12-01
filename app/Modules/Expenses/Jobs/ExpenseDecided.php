<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Jobs;

use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Notifications\ExpenseDecided as ExpenseDecidedMail;
use App\Modules\Expenses\Support\ProofClosing;
use App\Modules\Expenses\Support\Settlement;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use App\Modules\WorkerAccess\Data\PortalNotice;
use App\Support\Mxn;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the person, by email, that their request was rejected (with its reason), its money released, its receipts all
 * accepted (of an advance: with what they owe), or their advance settled (with what was returned or was missing); and, when
 * the company reaches them there, by WhatsApp that it was rejected, its advance released (with the day its proof is due) or
 * its reimbursement approved (with what is paid). The request is read again when it runs: one that moved on since tells
 * nothing. Only ids travel in the job; whoever left gets nothing. The mail goes first and then the WhatsApp (PortalNotices).
 */
final class ExpenseDecided implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $requestId, public readonly RequestStatus $status) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $request = ExpenseRequest::query()->find($this->requestId);
        $person = $request === null ? null : $roster->find($request->employee_id);

        if ($request === null || $request->status !== $this->status || $person === null || ! $person->active) {
            return;
        }

        if ($person->email !== null) {
            $this->mail($request, $company, $person->email, $person->name, $links);
        }

        $notice = $this->notice($request, $company, $person->id);

        if ($notice !== null) {
            $notices->send($notice);
        }
    }

    /** The WhatsApp of what the request became, if it has one: an advance approved or settled tells it by mail only. */
    private function notice(ExpenseRequest $request, CompanySummary $company, string $personId): ?PortalNotice
    {
        $advance = $request->kind === RequestKind::Advance;
        [$template, $words] = match (true) {
            $this->status === RequestStatus::Rejected => ['expense_rejected_v1', [Mxn::text($request->amount_cents)]],
            $this->status === RequestStatus::Released && $request->proof_due_on !== null => ['expense_advance_released_v1', [Mxn::text($request->released_cents ?? $request->amount_cents), PortalNotice::day($request->proof_due_on)]],
            $this->status === RequestStatus::Approved && ! $advance => ['expense_approved_v1', [Mxn::text(ProofClosing::toPay($request))]],
            default => [null, []],
        };

        return $template === null ? null : new PortalNotice($template, $personId, 'portal.expenses.show', [$company->tradeName, ...$words], $request->id);
    }

    private function mail(ExpenseRequest $request, CompanySummary $company, string $email, string $name, WorkerLinks $links): void
    {
        $reason = $this->status === RequestStatus::Rejected
            ? ExpenseApproval::query()->where('request_id', $request->id)->where('decision', ApprovalDecision::Rejected)->latest('decided_at')->value('reason')
            : null;

        $advance = $request->kind === RequestKind::Advance;
        // Of an advance whose proof was accepted: what is left over to return, or once settled what was returned and what
        // was missing (asked for as a reimbursement of its own).
        $owed = $advance && $this->status === RequestStatus::Approved ? ProofClosing::owed($request) : null;
        $missing = $advance && $this->status === RequestStatus::Settled ? ExpenseRequest::query()->where('parent_request_id', $request->id)->value('amount_cents') : null;

        // Of a reimbursement whose receipts were accepted: what is paid, less than asked when one was accepted up to its cap.
        $recognized = ! $advance && $this->status === RequestStatus::Approved ? ProofClosing::toPay($request) : $request->amount_cents;

        Notification::route('mail', $email)->notify(new ExpenseDecidedMail(
            $links->to('portal.expenses.requests.show', ['request' => $request->id]),
            $company,
            $name,
            $request->kind,
            // Of an advance, what was given of it once released: what it is proven and returned against.
            $request->released_cents ?? $request->amount_cents,
            $this->status,
            is_string($reason) ? $reason : null,
            new Settlement($owed, $advance && $this->status === RequestStatus::Settled ? $request->returned_cents : null, is_int($missing) ? $missing : null, $recognized < $request->amount_cents ? $recognized : null,
                // Nothing spent is nothing added to prove it (DeclareNothingSpent): what the company paid was spent all the same.
                $owed !== null && ! ExpenseLine::query()->where('request_id', $request->id)->where('phase', LinePhase::Actual)->exists()),
        ));
    }
}
