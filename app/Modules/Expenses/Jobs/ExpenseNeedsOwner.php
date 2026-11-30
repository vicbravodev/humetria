<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Jobs;

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Notifications\ExpenseNeedsOwner as ExpenseNeedsOwnerMail;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Members;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the owner, by email, that a request waited for accounting past the business days of the company: they may decide
 * in its place (diseño §5.4). The request is read again when it runs: one that moved on
 * since tells nobody. Only ids travel in the job.
 */
final class ExpenseNeedsOwner implements ShouldQueue, ShouldQueueAfterCommit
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
        $owner = $members->find($this->userId);

        if ($request === null || $request->status !== $this->status || $requester === null || $owner === null) {
            return;
        }

        Notification::route('mail', $owner->email)->notify(new ExpenseNeedsOwnerMail(route('tenant.expenses.requests.show', [$company->slug, $request->id]), $company, $owner->name, $requester->name, $request->kind->label(), $request->amount_cents));
    }
}
