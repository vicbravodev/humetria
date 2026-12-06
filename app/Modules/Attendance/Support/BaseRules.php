<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\AttendancePolicy;

/**
 * The rules each person is held to (criterio 4.1): those of their base center, the one their week and report live in
 * (4.2, 6.1), read today, also for past weeks; marking on a visit at another center does not change them, so nobody has two
 * in a week (the time of a start on a visit is still read at the visited center's clock, 2.6). The queries of
 * CenterPolicy::forMany, however many people.
 */
final class BaseRules
{
    /**
     * @param  array<string, string>  $centerByEmployee  the base work center of each person, by employee id
     * @return array<string, AttendancePolicy> by employee id
     */
    public static function of(array $centerByEmployee): array
    {
        $policies = CenterPolicy::forMany(array_values(array_unique($centerByEmployee)));

        return array_map(fn (string $centerId): AttendancePolicy => $policies[$centerId], $centerByEmployee);
    }
}
