<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Jobs;

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Notifications\ExpenseProofReminder as ExpenseProofReminderMail;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the person, by email, that the proof of their advance is due in a few days, or that its day went by without it. The
 * advance is read again when it runs: one already proven, or no longer overdue, tells nothing. Only ids travel in the job;
 * whoever has no email, or left, gets none.
 */
final class ExpenseProofReminder implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $requestId, public readonly bool $overdue) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links): void
    {
        $company = $companies->enter($this->tenantId);
        $request = ExpenseRequest::query()->find($this->requestId);
        $person = $request === null ? null : $roster->find($request->employee_id);

        // Still true when it runs: overdue and unresolved, or still to be proven and not overdue yet.
        $true = $this->overdue ? $request?->isOverdue() : $request?->status === RequestStatus::Released && $request->overdue_at === null;

        if ($request?->proof_due_on === null || $true !== true || $person === null || ! $person->active || $person->email === null) {
            return;
        }

        Notification::route('mail', $person->email)->notify(new ExpenseProofReminderMail(
            $links->to('portal.expenses.requests.show', ['request' => $request->id]),
            $company,
            $person->name,
            $request->released_cents ?? $request->amount_cents,
            $request->proof_due_on,
            $this->overdue,
            // Overdue in review: sent, with a rejected receipt the person has not replaced (isOverdue()).
            $request->status === RequestStatus::InReview,
        ));
    }
}
