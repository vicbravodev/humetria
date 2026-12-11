<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Jobs;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Actions\IssueAccessLink;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use App\Modules\WorkerAccess\Data\InvitationOutcome;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use App\Modules\WorkerAccess\Support\PortalPeople;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Invites one person of a center's batch. Only ids travel in the job: the link is made here, in the worker, and goes straight
 * into the email and the WhatsApp, so its token never sits in the queue, Horizon or failed_jobs. A person who left, nothing reaches by then,
 * created a key or got a link that still opens meanwhile, or is not the company's, or a blocked company, gets nothing. A
 * person has at most one waiting, so a batch sent twice before the worker runs emails them once. A mail server that hiccups
 * gets two more tries: when the email fails, IssueAccessLink revokes the link it just made, so the retry makes a new one and,
 * after the last try, the person is not counted as invited (a link that opens) and the next batch invites them again.
 */
final class SendWorkerInvitation implements ShouldBeUniqueUntilProcessing, ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Seconds a person's waiting invitation blocks another one. */
    public int $uniqueFor = 3600; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(public readonly string $tenantId, public readonly string $employeeId, public readonly int $userId) {}

    public function uniqueId(): string
    {
        return "{$this->tenantId}:{$this->employeeId}";
    }

    public function handle(Companies $companies, PortalPeople $people, WorkerCredentials $credentials, IssueAccessLink $issue): void
    {
        $company = $companies->enter($this->tenantId);
        $person = $people->find($this->employeeId);

        if ($company->blocked || $person === null || ! $person->active) {
            return;
        }

        $reason = match (true) {
            ($credentials->countsByEmployee([$person->id])[$person->id]->active ?? 0) > 0 => 'has_key',
            (WorkerAccessLink::issuedWaiting([$person->id])[$person->id] ?? null)?->open() === true => 'has_link',
            default => null,
        };

        if ($reason !== null) {
            Log::info('worker_access.invitation_skipped', ['tenant_id' => $this->tenantId, 'employee_id' => $person->id, 'reason' => $reason]);

            return;
        }

        try {
            $outcome = $issue->handle($person->id, $this->userId, handOver: false);
        } catch (Throwable $failure) {
            // RH was told the batch went out: the log says whose email did not. Ids only; the job still fails.
            Log::error('worker_access.invitation_email_failed', ['tenant_id' => $this->tenantId, 'employee_id' => $person->id]);

            throw $failure;
        }

        // No channel reaches them by now (no email, and their WhatsApp is off or the quota used up): RH hands theirs over.
        if ($outcome->status === InvitationOutcome::UNREACHABLE) {
            Log::info('worker_access.invitation_skipped', ['tenant_id' => $this->tenantId, 'employee_id' => $person->id, 'reason' => 'unreachable']);
        }
    }
}
