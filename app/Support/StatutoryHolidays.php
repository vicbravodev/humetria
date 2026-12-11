<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The mandatory rest days of LFT art. 74 that a calendar can tell, for the business days of Gastos and the next days of the
 * worker app. Its own, so both count the same with or without Vacaciones; the election day (fraction IX) depends on electoral
 * laws and is left out.
 */
final class StatutoryHolidays
{
    /** The first year 1 October was the day the federal executive changes (fraction VII, reformed DOF 30-09-2024). */
    // @pest-mutate-ignore: DecrementInteger,IncrementInteger
    private const int FIRST_TRANSFER = 2024;

    /**
     * @return list<string> Y-m-d, in order
     */
    public static function for(int $year): array
    {
        $transfer = $year >= self::FIRST_TRANSFER && ($year - self::FIRST_TRANSFER) % 6 === 0;

        return [
            "{$year}-01-01",
            self::monday($year, 2, 1),
            self::monday($year, 3, 3),
            "{$year}-05-01",
            "{$year}-09-16",
            ...($transfer ? ["{$year}-10-01"] : []),
            self::monday($year, 11, 3),
            "{$year}-12-25",
        ];
    }

    /** The nth Monday of a month. */
    private static function monday(int $year, int $month, int $nth): string
    {
        $first = CarbonImmutable::parse(sprintf('%04d-%02d-01', $year, $month));

        return $first->addDays((8 - $first->dayOfWeekIso) % 7 + 7 * ($nth - 1))->toDateString();
    }
}
