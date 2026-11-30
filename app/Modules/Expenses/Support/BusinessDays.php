<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use Carbon\CarbonImmutable;

/**
 * Monday to Friday without the rest days of LFT art. 74: the days the next manager waits and an advance is proved in
 * (diseño §5.5). The holidays a company adds in Vacaciones do not count here.
 */
final class BusinessDays
{
    /** The day that many business days after `$from`, at the same hour; a weekend or holiday `$from` counts from the next one. */
    public static function add(CarbonImmutable $from, int $days): CarbonImmutable
    {
        $day = $from;

        for ($left = $days; $left > 0;) {
            $day = $day->addDay();

            if (self::isBusinessDay($day)) {
                $left--;
            }
        }

        return $day;
    }

    /** The business days after `$from` up to `$to` included; none when `$to` is not after it. */
    public static function between(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $count = 0;

        for ($day = $from->addDay()->startOfDay(); $day <= $to; $day = $day->addDay()) {
            $count += self::isBusinessDay($day) ? 1 : 0;
        }

        return $count;
    }

    private static function isBusinessDay(CarbonImmutable $day): bool
    {
        return ! $day->isWeekend() && ! in_array($day->toDateString(), StatutoryHolidays::for($day->year), true);
    }
}
