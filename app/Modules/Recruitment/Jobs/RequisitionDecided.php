<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\RequisitionApproval;
use App\Modules\Recruitment\Notifications\RequisitionDecided as RequisitionDecidedMail;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Tells who asked, by email, what RH answered (or the change RH asks for), with the address of their portal. The requisition is read again when it
 * runs; a manager without an email gets none, and that is logged.
 */
final class RequisitionDecided implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $requisitionId) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links): void
    {
        $company = $companies->enter($this->tenantId);
        $requisition = Requisition::query()->find($this->requisitionId);

        if ($requisition === null || ! in_array($requisition->status, [RequisitionStatus::Approved, RequisitionStatus::Rejected, RequisitionStatus::ChangesRequested], true)) {
            return;
        }

        $person = $roster->find($requisition->requested_by_employee_id);

        if ($person === null || $person->email === null) {
            Log::info('recruitment.requisition_decision_not_emailed', ['requisition_id' => $requisition->id]);

            return;
        }

        $note = $requisition->change_note ?? RequisitionApproval::query()->where('requisition_id', $requisition->id)->orderByDesc('step')->value('note');
        Notification::route('mail', $person->email)->notify(new RequisitionDecidedMail(
            $links->to('portal.hiring.show'), $company, $person->name, $requisition->job_title, $requisition->status, is_string($note) ? $note : null,
        ));
    }
}
