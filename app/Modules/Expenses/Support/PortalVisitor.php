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
}
