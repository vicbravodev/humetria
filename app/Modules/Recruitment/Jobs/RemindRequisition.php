<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Notifications\RequisitionWaiting;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Members;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Reminds everyone who may approve requisitions that one has waited too long. Read again when it runs: one answered or
 * withdrawn since tells nobody.
 */
final class RemindRequisition implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $requisitionId, public readonly int $days) {}

    public function handle(Companies $companies, Members $members): void
    {
        $company = $companies->enter($this->tenantId);
        $requisition = Requisition::query()->find($this->requisitionId);

        if ($requisition === null || $requisition->status !== RequisitionStatus::Pending) {
            return;
        }

        $mail = new RequisitionWaiting(route('tenant.recruitment.requisitions.index', $company->slug), $company, $requisition->job_title, $this->days);

        foreach ($members->holding('approve-requisitions') as $member) {
            Notification::route('mail', $member->email)->notify($mail);
        }
    }
}
