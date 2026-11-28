<?php

declare(strict_types=1);

namespace App\Modules\Organization\Contracts;

use App\Modules\Organization\Data\NewcomerEntry;

/**
 * The people of the current company as Ingreso and the person's portal read them: whoever is still incomplete too. A hire
 * comes without gender (their CURP brings it) and maybe without an area, a union's roster without a center: the Roster
 * leaves them out, since a tool cannot place them, but their onboarding, in their own portal, is exactly what completes
 * them. Never contact data beyond the email their own onboarding and portal emails go to.
 */
interface Newcomers
{
    /** A person by id, deactivated ones included; null outside the company. */
    public function find(string $employeeId): ?NewcomerEntry;

    /**
     * People by id, deactivated ones included; ids outside the company are left out.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, NewcomerEntry> by id
     */
    public function findMany(array $employeeIds): array;

    /**
     * The ids of everyone whose name or employee number has what was typed (case and accents aside), deactivated ones included.
     *
     * @return list<string>
     */
    public function matchingIds(string $search): array;

    /**
     * The active people whose name or number has what was typed, by name, up to a limit: for a field that searches them.
     *
     * @return list<NewcomerEntry>
     */
    public function active(string $search, int $limit): array;
}
