<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\WorkerAccess\Contracts\WorkerSession;
use App\Modules\WorkerAccess\Data\WorkerIdentity;

/**
 * Who opens a Gastos page of the person: the person of the session, whose work center has Gastos on (diseño §5.7). Anyone
 * else is a 404 that says nothing more.
 */
final readonly class PortalVisitor
{
    public function __construct(private WorkerSession $session, private CenterAccess $access) {}

    public function current(): WorkerIdentity
    {
        $person = $this->session->current();

        if ($person === null || ! $this->access->enabledFor($person->employeeId)) {
            abort(404);
        }

        return $person;
    }

    /**
     * The person of the session, whatever their own center: a manager answers their team's requests even where they
     * themself cannot ask (what is not theirs to answer is still a 404, DecideAsManager).
     */
    public function manager(): WorkerIdentity
    {
        return $this->session->current() ?? abort(404);
    }

    /** Whether the person of the session can ask for expenses themself: their center has Gastos on. */
    public function asks(WorkerIdentity $person): bool
    {
        return $this->access->enabledFor($person->employeeId);
    }
}
