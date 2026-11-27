<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Jobs;

use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Notifications\ExpenseDecided as ExpenseDecidedMail;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the person, by email, that their request was rejected (with its reason), its money released, or its receipts all
 * accepted. The request is read
 * again when it runs: one that moved on since tells nothing. Only ids travel in the job; whoever has no email, or left, gets
 * none.
 */
final class ExpenseDecided implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3;

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300];

    public function __construct(public readonly string $tenantId, public readonly string $requestId, public readonly RequestStatus $status) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links): void
    {
        $company = $companies->enter($this->tenantId);
        $request = ExpenseRequest::query()->find($this->requestId);
        $person = $request === null ? null : $roster->find($request->employee_id);

        if ($request === null || $request->status !== $this->status || $person === null || ! $person->active || $person->email === null) {
            return;
        }

        $reason = $this->status === RequestStatus::Rejected
            ? ExpenseApproval::query()->where('request_id', $request->id)->where('decision', ApprovalDecision::Rejected)->latest('decided_at')->value('reason')
            : null;

        Notification::route('mail', $person->email)->notify(new ExpenseDecidedMail($links->to('portal.expenses.requests.show', ['request' => $request->id]), $company, $person->name, $request->kind->label(), $request->amount_cents, $this->status, is_string($reason) ? $reason : null));
    }
}
