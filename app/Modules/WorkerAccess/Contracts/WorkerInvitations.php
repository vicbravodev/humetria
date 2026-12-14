<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Contracts;

use App\Modules\WorkerAccess\Data\InvitationOutcome;

/**
 * RH invites a person of the current company to their portal: a link good once for 48 hours that lets them create their
 * key. It revokes every link of theirs that still opened.
 */
interface WorkerInvitations
{
    /** `$issuedBy` is the RH user who invites. */
    public function send(string $employeeId, int $issuedBy): InvitationOutcome;

    /**
     * Queues the invitation of each active person of the company given whom a channel reaches (their email, or a WhatsApp
     * the company may send it by): the link is made in the worker, never here. Who no channel reaches is only counted, for
     * RH to hand theirs over from Accesos.
     *
     * @param  list<string>  $employeeIds
     * @return array{queued: int, unreachable: int}
     */
    public function queue(array $employeeIds, int $issuedBy): array;
}
