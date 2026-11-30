<?php

declare(strict_types=1);

namespace App\Modules\Organization\Contracts;

/**
 * The areas of the current company, as other modules read them.
 */
interface Areas
{
    /** An area's name; null outside the company. */
    public function name(string $areaId): ?string;

    /**
     * Several areas' names at once; ids outside the company are left out.
     *
     * @param  list<string>  $areaIds
     * @return array<string, string> by id
     */
    public function names(array $areaIds): array;

    /**
     * The names of the areas whose name has what was typed (accents and case ignored), by name, at most twenty; all of
     * them, up to twenty, when nothing was typed. For a field of another module that stores the area by its name.
     *
     * @return list<string>
     */
    public function search(string $query): array;
}
