<?php

declare(strict_types=1);

namespace App\Modules\Leave\Jobs;

use App\Modules\Leave\Enums\RequestStatus;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Notifications\RequestDecided as RequestDecidedMail;
use App\Modules\Leave\Support\RequestSummary;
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
 * Tells who asked what was answered, through the channel the company reaches them by: by WhatsApp a notice with the day it starts
 * and no detail, whose button opens their vacations; by email the answer, with the address of their vacations in their pages.
 * The request is read again when it runs: one cancelled since is no longer answered, and tells nobody. `$mailOnly`: the WhatsApp
 * could not be delivered, so the email goes. Whoever has no channel gets nothing.
 */
final class RequestDecided implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3;

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'leave_decision_v1';

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300];

    public function __construct(public readonly string $tenantId, public readonly string $requestId, public readonly bool $mailOnly = false) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $request = LeaveRequest::query()->find($this->requestId);

        if ($request === null || ! in_array($request->status, [RequestStatus::Approved, RequestStatus::Rejected, RequestStatus::Taken], true)) {
            return;
        }

        $person = $roster->find($request->employee_id);
        $mail = $this->mailOnly ? $person?->email : $notices->send(new PortalNotice(self::TEMPLATE, $request->employee_id, 'portal.vacations.show', [$company->tradeName, PortalNotice::day($request->starts_on)], $request->id));

        if ($person !== null && $mail !== null) {
            Notification::route('mail', $mail)->notify(new RequestDecidedMail($links->to('portal.vacations.show'), $company, $person->name, RequestSummary::of($request), $request->status !== RequestStatus::Rejected, $request->rejection_reason));
        }
    }
}
