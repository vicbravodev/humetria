<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\WorkerAccess\Contracts\WorkerSession;
use App\Modules\WorkerAccess\Data\WorkerIdentity;

/**
 * Who opens a Gastos page of the person: the person of the session, whatever their own center. What they already asked for
 * stays theirs to see and finish after their center switched Gastos off (or they moved to one without it); only asking for
 * something new needs it on (diseño §5.7, final ruling #1). Without a session, a 404 that says nothing more.
 */
final readonly class PortalVisitor
{
    public function __construct(private WorkerSession $session, private CenterAccess $access) {}

    /**
     * The person of the session: of their own requests, the actions themselves check they are theirs; a manager answers
     * their team's (what is not theirs to answer is a 404, DecideAsManager).
     */
    public function current(): WorkerIdentity
    {
        return $this->session->current() ?? abort(404);
    }

    /** Whether the person of the session can ask for expenses themself: their center has Gastos on. */
    public function asks(WorkerIdentity $person): bool
    {
        return $this->access->enabledFor($person->employeeId);
    }

    /** Whether «Mis gastos» is theirs to open: they can ask, or something they asked for is not resolved yet. */
    public function keeps(WorkerIdentity $person): bool
    {
        return $this->asks($person) || PortalPages::hasOpen($person->employeeId);
    }
}
