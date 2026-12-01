<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Jobs;

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Notifications\ExpenseToApprove as ExpenseToApproveMail;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use App\Modules\WorkerAccess\Data\PortalNotice;
use App\Support\Mxn;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells a manager that a request of their team is theirs to answer, by email and, when the company reaches them there, by
 * WhatsApp: a notice with the company and the amount, whose button opens the requests of their team. The request is read
 * again when it runs: one that was answered, cancelled or handed to someone else since is no longer theirs, and tells
 * nobody. Only ids travel in the job; whoever left gets nothing, and nobody does when the person who asked can no longer be
 * read. The mail goes first and then the WhatsApp (PortalNotices): a retry after a mail hiccup never queues a second one.
 */
final class ExpenseToApprove implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'expense_to_approve_v1';

    public function __construct(public readonly string $tenantId, public readonly string $requestId, public readonly string $managerId) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $request = ExpenseRequest::query()->find($this->requestId);

        if ($request === null || $request->status !== RequestStatus::AwaitingManager || $request->approver_employee_id !== $this->managerId) {
            return;
        }

        $people = $roster->findMany([$request->employee_id, $this->managerId]);
        $manager = $people[$this->managerId] ?? null;
        $requester = $people[$request->employee_id] ?? null;

        if ($requester === null || $manager === null || ! $manager->active) {
            return;
        }

        if ($manager->email !== null) {
            Notification::route('mail', $manager->email)->notify(new ExpenseToApproveMail($links->to('portal.expenses.team.show'), $company, $manager->name, $requester->name, $request->kind->label(), $request->amount_cents));
        }

        $notices->send(new PortalNotice(self::TEMPLATE, $manager->id, 'portal.expenses.team.show', [$company->tradeName, Mxn::text($request->amount_cents)], $request->id));
    }
}
