<?php

declare(strict_types=1);

namespace App\Modules\Leave\Jobs;

use App\Modules\Leave\Enums\RequestStatus;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Notifications\RequestWithdrawn as RequestWithdrawnMail;
use App\Modules\Leave\Support\RequestSummary;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the person, by email, that their request was cancelled: by RH, or because all its days went by and nobody answered
 * it (`$lapsed`). The request is read again when it runs: one that is not cancelled tells nobody. Whoever has no email gets
 * none.
 */
final class RequestWithdrawn implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3;

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300];

    public function __construct(public readonly string $tenantId, public readonly string $requestId, public readonly bool $lapsed = false) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links): void
    {
        $company = $companies->enter($this->tenantId);
        $request = LeaveRequest::query()->find($this->requestId);

        if ($request === null || $request->status !== RequestStatus::Cancelled) {
            return;
        }

        $person = $roster->find($request->employee_id);

        if ($person?->email !== null) {
            Notification::route('mail', $person->email)->notify(new RequestWithdrawnMail($links->to('portal.vacations.show'), $company, $person->name, RequestSummary::of($request), $this->lapsed));
        }
    }
}
