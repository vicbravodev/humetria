<?php

declare(strict_types=1);

namespace App\Modules\Seating\Jobs;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Seating\Enums\AssessmentStatus;
use App\Modules\Seating\Models\RiskAcknowledgment;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Notifications\RisksToConfirm;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells a person their current signed assessment is waiting for their confirmation, by email and, when the company reaches them
 * there, by WhatsApp: by WhatsApp a notice with no detail whose button opens their Ley Silla page, by email the address of that
 * page (no credential: they enter first). Only ids travel in the job. Nothing is sent when they already confirmed it, have no
 * channel, left, or the company may not be used; a person has at most one waiting. The mail goes first and then the WhatsApp
 * (PortalNotices, decision 1): a retry after a mail hiccup never queues a second one. One queued `mail: false` (the month's mail
 * quota ran out) sends only the WhatsApp, and waits apart (`:nomail`), so it never keeps out a later one with mail.
 */
final class SendRisksToConfirm implements ShouldBeUniqueUntilProcessing, ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Seconds a person's waiting request blocks another one. */
    public int $uniqueFor = 600; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'seating_risks_v1';

    public function __construct(public readonly string $tenantId, public readonly string $employeeId, public readonly bool $mail = true) {}

    public function uniqueId(): string
    {
        return "{$this->tenantId}:{$this->employeeId}".($this->mail ? '' : ':nomail');
    }

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $person = $roster->find($this->employeeId);

        if ($company->stopped('seating') || $person === null || ! $person->active) {
            return;
        }

        $current = RiskAssessment::query()->where('employee_id', $person->id)->where('status', AssessmentStatus::Signed)->latest('signed_at')->first(['id']);

        if ($current === null || RiskAcknowledgment::query()->where('assessment_id', $current->id)->exists()) {
            return;
        }

        if ($this->mail && $person->email !== null) {
            Notification::route('mail', $person->email)->notify(new RisksToConfirm($links->to('portal.seating.show'), $person->name, $company));
        }

        $notices->send(new PortalNotice(self::TEMPLATE, $person->id, 'portal.seating.show', [$company->tradeName], $current->id));
    }
}
