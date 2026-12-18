<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

/**
 * The day a company must keep its electronic record of the working day, by its number of people (Disposiciones de la
 * STPS, Transitorio Segundo): large companies (251 or more) on 1 May 2027, medium ones (51 to 250) on 1 January 2029, small
 * ones (11 to 50) on 1 January 2030. A micro company (up to 10) has no day: the Quinta, fr. I, may exempt it.
 */
final class ImplementationCalendar
{
    /** @var array<int, string> The smallest company of each step and its day, the largest first. */
    private const array STEPS = [251 => '2027-05-01', 51 => '2029-01-01', 11 => '2030-01-01'];

    /** The day, as Y-m-d, for a company of this many people; null for a micro company. */
    public static function dueFor(int $people): ?string
    {
        foreach (self::STEPS as $smallest => $due) {
            if ($people >= $smallest) {
                return $due;
            }
        }

        return null;
    }
}
