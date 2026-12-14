<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Jobs;

use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Notifications\ExpenseDraftsOnLeave as ExpenseDraftsOnLeaveMail;
use App\Modules\Expenses\Support\DraftRetention;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Data\MemberSummary;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells one person of HR or accounting, by email, that a person left with expenses kept to ask for later (plan «Por
 * enviar», §5, P4): how many, the total and the day they go. Everything is read again when it runs: a person back at work,
 * expenses gone since, Gastos off for the company or the person's work center, or a member who is no longer told, tell
 * nobody. Only ids travel in the job. Queued by the nightly cleanup.
 */
final class ExpenseDraftsOnLeave implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $employeeId, public readonly int $userId) {}

    public function handle(Companies $companies, Roster $roster, ExpenseNotifier $notifier): void
    {
        $company = $companies->enter($this->tenantId);
        $person = $roster->find($this->employeeId);

        if ($company->stopped('expenses') || $person === null || $person->active || ! ExpenseCenter::query()->where('work_center_id', $person->workCenterId)->exists()) {
            return;
        }

        $kept = ExpenseDraft::query()->where('employee_id', $person->id)->whereNotNull('leave_noticed_at')->get(['id', 'amount_cents', 'leave_noticed_at']);
        $told = null;
        $total = 0;

        foreach ($kept as $draft) {
            $total += $draft->amount_cents;
            $told = $told === null || $draft->leave_noticed_at < $told ? $draft->leave_noticed_at : $told;
        }

        $member = array_find($notifier->toldOfLeave($person->email), fn (MemberSummary $member): bool => $member->userId === $this->userId);

        if ($told !== null && $member !== null) {
            Notification::route('mail', $member->email)->notify(new ExpenseDraftsOnLeaveMail(route('tenant.dashboard', $company->slug), $company, $member->name, $person->name,
                $kept->count(), $total, DraftRetention::leftOn($person->terminatedOn, $told)));
        }
    }
}
