<?php

declare(strict_types=1);

namespace App\Modules\Organization\Contracts;

use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Organization\Data\RosterQuery;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The people of the current company, as other modules read them.
 */
interface Roster
{
    /**
     * The active people of a work center, by name.
     *
     * @return list<RosterEntry>
     */
    public function activeIn(string $workCenterId): array;

    /**
     * Only the ids of the active people of a work center: for counting and asking without hydrating each one.
     *
     * @return list<string>
     */
    public function activeIdsIn(string $workCenterId): array;

    /**
     * The ids of the active people of several work centers at once, by center (a center with nobody is there with an empty list).
     *
     * @param  list<string>  $workCenterIds
     * @return array<string, list<string>>
     */
    public function activeIdsInMany(array $workCenterIds): array;

    /**
     * Of the people given, the ones still active, wherever they work now: in one query.
     *
     * @param  list<string>  $employeeIds
     * @return list<string>
     */
    public function activeAmong(array $employeeIds): array;

    /**
     * The names of everyone in the company, deactivated ones included: to know a person when a text names one.
     *
     * @return list<string>
     */
    public function names(): array;

    /** A person by id, deactivated ones included; null outside the company. */
    public function find(string $employeeId): ?RosterEntry;

    /**
     * People by id, in the order of their names, deactivated ones included; ids outside the company are left out.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, RosterEntry> by id
     */
    public function findMany(array $employeeIds): array;

    /**
     * The people a query matches, by name, a page at a time.
     *
     * @return LengthAwarePaginator<int, RosterEntry>
     */
    public function page(RosterQuery $query, int $perPage = 25, string $pageName = 'page'): LengthAwarePaginator;

    /**
     * The ids of everyone a query matches, by name.
     *
     * @return list<string>
     */
    public function matchingIds(RosterQuery $query): array;

    /**
     * The id of whoever has each employee number, whatever its case, deactivated ones included; a number nobody of the
     * company has is left out.
     *
     * @param  list<string>  $numbers
     * @return array<string, string> employee id by number, as it was asked
     */
    public function idsByEmployeeNumber(array $numbers): array;

    /**
     * The ids of the active people whose email is `$email` (kept in lower case; asked trimmed, whatever its case). None for an
     * empty one.
     *
     * @return list<string>
     */
    public function idsByEmail(string $email): array;
}
