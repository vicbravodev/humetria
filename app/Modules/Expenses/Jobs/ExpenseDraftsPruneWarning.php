<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Jobs;

use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Notifications\ExpenseDraftsPruneWarning as ExpenseDraftsPruneWarningMail;
use App\Modules\Expenses\Support\DraftRetention;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the person that the expenses they keep to ask for later, unchanged in almost 90 days, go in 7 days (plan «Por
 * enviar», §5, P5): by email and, when the company reaches them there, by WhatsApp (whose template waits for Meta: until it
 * approves it, the notice goes by mail only). The expenses are read again when it runs: the ones the person revived, sent or
 * dropped since tell nothing, and nothing goes while Gastos is off for the company or the person's work center, or to whoever
 * left. Only ids travel in the job. Queued by the nightly cleanup, it waits until 8 in the morning (ExpenseNotifier).
 */
final class ExpenseDraftsPruneWarning implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $employeeId) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $person = $roster->find($this->employeeId);

        if ($company->stopped('expenses') || $person === null || ! $person->active || ! ExpenseCenter::query()->where('work_center_id', $person->workCenterId)->exists()) {
            return;
        }

        $warned = ExpenseDraft::query()->where('employee_id', $person->id)->whereNotNull('prune_warned_at')->get(['id', 'touched_at', 'prune_warned_at', 'xml_path', 'pdf_path', 'photo_path']);
        $goneOn = null;

        foreach ($warned as $draft) {
            $day = DraftRetention::prunedOn($draft->touched_at, $draft->prune_warned_at);
            $goneOn = $goneOn === null || $day < $goneOn ? $day : $goneOn;
        }

        if ($goneOn === null) {
            return;
        }

        $withoutReceipt = $warned->filter(fn (ExpenseDraft $draft): bool => $draft->xml_path === null && $draft->pdf_path === null && $draft->photo_path === null)->count();

        if ($person->email !== null) {
            Notification::route('mail', $person->email)->notify(new ExpenseDraftsPruneWarningMail($links->to('portal.expenses.show'), $company, $person->name, $warned->count(), $withoutReceipt, $goneOn));
        }

        $notices->send(new PortalNotice('expense_drafts_prune_v1', $person->id, 'portal.expenses.show', [$company->tradeName, PortalNotice::day($goneOn)], $person->id));
    }
}
