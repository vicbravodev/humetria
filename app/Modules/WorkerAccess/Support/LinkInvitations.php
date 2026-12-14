<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\WorkerAccess\Actions\IssueAccessLink;
use App\Modules\WorkerAccess\Contracts\WorkerInvitations;
use App\Modules\WorkerAccess\Data\InvitationOutcome;
use App\Modules\WorkerAccess\Jobs\SendWorkerInvitation;
use Illuminate\Support\Facades\Log;

final readonly class LinkInvitations implements WorkerInvitations
{
    public function __construct(private IssueAccessLink $issue, private Roster $roster, private InvitationReach $reach, private CurrentTenant $tenant) {}

    public function send(string $employeeId, int $issuedBy): InvitationOutcome
    {
        return $this->issue->handle($employeeId, $issuedBy);
    }

    public function queue(array $employeeIds, int $issuedBy): array
    {
        $done = ['queued' => 0, 'unreachable' => 0];

        foreach ($this->roster->findMany($employeeIds) as $person) {
            if (! $person->active) {
                continue;
            }

            if (! $this->reach->reaches($person)) {
                $done['unreachable']++;

                continue;
            }

            SendWorkerInvitation::dispatch($this->tenant->id(), $person->id, $issuedBy);
            $done['queued']++;
        }

        Log::info('worker_access.invitations_queued', $done);

        return $done;
    }
}
