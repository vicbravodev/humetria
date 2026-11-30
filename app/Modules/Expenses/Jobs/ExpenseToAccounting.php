<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Jobs;

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Notifications\ExpenseToRelease;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\ProofClosing;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Data\MemberSummary;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells one person of accounting, by email, that a request reached it: an advance to release, a reimbursement to review, or an advance the
 * person cancelled that waits for the return of what was not proven.
 * Everyone who approves as accounting gets their own job (the first to answer decides), and nobody is told of what they
 * asked for themself. The request and the permission are read again when it runs: one that moved on since, or a person who
 * no longer approves (or an owner, once someone of accounting does), tells nobody. Only ids travel in the job.
 */
final class ExpenseToAccounting implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $requestId, public readonly RequestStatus $status, public readonly int $userId) {}

    public function handle(Companies $companies, Roster $roster, Members $members): void
    {
        $company = $companies->enter($this->tenantId);
        $request = ExpenseRequest::query()->find($this->requestId);
        $requester = $request === null ? null : $roster->find($request->employee_id);

        if ($request === null || $request->status !== $this->status || $requester === null) {
            return;
        }

        $member = array_find(ExpenseNotifier::accountants($members->holding('approve-expenses-accounting'), $requester->email), fn (MemberSummary $member): bool => $member->userId === $this->userId);

        if ($member !== null) {
            Notification::route('mail', $member->email)->notify(new ExpenseToRelease(route('tenant.expenses.requests.show', [$company->slug, $request->id]), $company, $member->name, $requester->name, $request->kind->label(), $request->released_cents ?? $request->amount_cents, $this->status === RequestStatus::InReview, $this->status === RequestStatus::Approved ? ProofClosing::owed($request) : null));
        }
    }
}
