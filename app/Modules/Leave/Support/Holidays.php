<?php

declare(strict_types=1);

namespace App\Modules\Leave\Support;

use App\Modules\Leave\Models\LeaveHoliday;
use Carbon\CarbonImmutable;

/**
 * The days nobody of the current company works (criterio C-04): those of LFT art. 74 and the ones the company added.
 */
final class Holidays
{
    /**
     * @return list<string> Y-m-d, in order and once each, both ends included
     */
    public static function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = LeaveHoliday::query()->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get(['date'])->map(fn (LeaveHoliday $holiday): string => $holiday->date->toDateString())->all();
        $days = array_values(array_unique([...$days, ...self::ofLaw($from, $to)]));
        sort($days);

        return $days;
    }

    /**
     * Those of LFT art. 74 alone: what a company without Vacaciones y permisos rests, the ones it set there aside.
     *
     * @return list<string> Y-m-d, in order and once each, both ends included
     */
    public static function ofLaw(CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$first, $last] = [$from->toDateString(), $to->toDateString()];
        $days = [];

        for ($year = $from->year; $year <= $to->year; $year++) {
            foreach (StatutoryHolidays::for($year) as $day) {
                if ($first <= $day && $day <= $last) {
                    $days[] = $day;
                }
            }
        }

        return $days;
    }
}
