<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Organization\Contracts\Newcomers;

/**
 * The person of a portal, complete or not: a hire comes without gender (their CURP brings it, in their own portal) and
 * maybe without an area or a center, which the Roster asks for since a tool places people by them. A portal only needs to
 * know who they are, so it reads Newcomers. Only someone without a name (a union's roster that never gave it) has none:
 * nothing would greet them.
 */
final readonly class PortalPeople
{
    public function __construct(private Newcomers $newcomers) {}

    /** A person of the current company by id, deactivated ones included; null outside it or without a name. */
    public function find(string $employeeId): ?PortalPerson
    {
        $entry = $this->newcomers->find($employeeId);

        return $entry === null || $entry->name === null ? null : new PortalPerson($entry->id, $entry->name, $entry->email, $entry->active, $entry->workCenterId);
    }
}
