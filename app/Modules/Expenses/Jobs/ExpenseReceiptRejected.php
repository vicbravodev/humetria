<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Jobs;

use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Notifications\ExpenseReceiptRejected as ExpenseReceiptRejectedMail;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the person, by email, that accounting rejected one of their receipts, with the reason they are owed, to replace it
 * or take it out. The line is read again when it runs: one replaced or taken out since tells nothing. Only ids travel in the
 * job; whoever has no email, or left, gets none.
 */
final class ExpenseReceiptRejected implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $lineId) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links): void
    {
        $company = $companies->enter($this->tenantId);
        $line = ExpenseLine::query()->find($this->lineId);
        $request = $line === null ? null : ExpenseRequest::query()->find($line->request_id);
        $person = $request === null ? null : $roster->find($request->employee_id);

        if ($line === null || $request === null || $line->status !== LineStatus::Rejected || $person === null || ! $person->active || $person->email === null) {
            return;
        }

        $category = ExpenseCategory::query()->whereKey($line->category_id)->value('name');

        Notification::route('mail', $person->email)->notify(new ExpenseReceiptRejectedMail(
            $links->to('portal.expenses.requests.show', ['request' => $request->id]),
            $company,
            $person->name,
            is_string($category) ? $category : '',
            $line->amount_cents,
            $line->rejection_reason ?? '',
        ));
    }
}
