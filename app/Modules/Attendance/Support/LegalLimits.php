<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Tenancy\Contracts\Timezones;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The limits of the 2026 reform of the working day, in minutes (docs/normas/jornada/criterios.md, 2.1 to 2.4).
 * A year before the reform takes 2026's limits; one after it, 2030's.
 */
final class LegalLimits
{
    /** Art. 66: at most 4 overtime hours in a day... */
    public const int DAILY_OVERTIME_MAX = 240; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** ...on at most 4 days of the week. */
    public const int OVERTIME_DAYS_MAX = 4; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Art. 68: ordinary plus overtime never above 12 hours a day. */
    public const int DAY_TOTAL_MAX = 720; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Art. 68: overtime beyond the cap of art. 66 (paid triple) at most 4 hours a week. */
    public const int TRIPLE_WEEKLY_MAX = 240; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Transitorio segundo: weekly ordinary hours by year. */
    private const array WEEKLY_ORDINARY_HOURS = [2026 => 48, 2027 => 46, 2028 => 44, 2029 => 42, 2030 => 40]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Transitorio cuarto: weekly overtime hours by year. */
    private const array WEEKLY_OVERTIME_HOURS = [2026 => 9, 2027 => 9, 2028 => 10, 2029 => 11, 2030 => 12]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public static function weeklyOrdinaryMinutes(int $year): int
    {
        return self::WEEKLY_ORDINARY_HOURS[self::reformYear($year)] * 60;
    }

    public static function weeklyOvertimeCapMinutes(int $year): int
    {
        return self::WEEKLY_OVERTIME_HOURS[self::reformYear($year)] * 60;
    }

    /** The same cap in whole hours: the most a company's internal cap may be (criterio 2.3). */
    public static function weeklyOvertimeCapHours(int $year): int
    {
        return self::WEEKLY_OVERTIME_HOURS[self::reformYear($year)];
    }

    /** The same cap for the year in course where the company is: the most an internal cap, the company's or a center's, may be. */
    public static function currentWeeklyOvertimeCapHours(Timezones $timezones): int
    {
        return self::weeklyOvertimeCapHours(CarbonImmutable::now($timezones->forTenant())->year);
    }

    /**
     * The year whose limits a week takes (criterio 2.1): its Sunday's. A week that crosses the 1st of January takes the new
     * year's, the lower ordinary maximum, as the reading most favourable to the person (art. 18).
     */
    public static function yearOfWeek(CarbonInterface $monday): int
    {
        return $monday->addDays(6)->year;
    }

    public static function dailyOrdinaryMinutes(ShiftType $shift): int
    {
        return match ($shift) {
            ShiftType::Day => 480,
            ShiftType::Night => 420,
            ShiftType::Mixed => 450,
        };
    }

    /** @return 2026|2027|2028|2029|2030 */
    private static function reformYear(int $year): int
    {
        return max(2026, min(2030, $year));
    }
}
