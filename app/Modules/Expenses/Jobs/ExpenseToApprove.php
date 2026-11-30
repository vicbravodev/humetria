<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Jobs;

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Notifications\ExpenseToApprove as ExpenseToApproveMail;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells a manager, by email, that a request of their team is theirs to answer. The request is read again when it runs: one
 * that was answered, cancelled or handed to someone else since is no longer theirs, and tells nobody. Only ids travel in
 * the job; whoever has no email, or left, gets none, and nobody does when the person who asked can no longer be read.
 */
final class ExpenseToApprove implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $requestId, public readonly string $managerId) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links): void
    {
        $company = $companies->enter($this->tenantId);
        $request = ExpenseRequest::query()->find($this->requestId);

        if ($request === null || $request->status !== RequestStatus::AwaitingManager || $request->approver_employee_id !== $this->managerId) {
            return;
        }

        $people = $roster->findMany([$request->employee_id, $this->managerId]);
        $manager = $people[$this->managerId] ?? null;
        $requester = $people[$request->employee_id] ?? null;

        if ($requester !== null && $manager !== null && $manager->active && $manager->email !== null) {
            Notification::route('mail', $manager->email)->notify(new ExpenseToApproveMail($links->to('portal.expenses.team.show'), $company, $manager->name, $requester->name, $request->kind->label(), $request->amount_cents));
        }
    }
}
