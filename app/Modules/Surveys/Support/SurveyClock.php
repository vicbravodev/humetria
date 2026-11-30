<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use Carbon\CarbonImmutable;

/**
 * The only rule of which day it is for an application: the display time zone's calendar (Mexico's), not UTC's. An
 * application opens at 00:00 of its first day there and takes answers until its last day ends there.
 */
final class SurveyClock
{
    /** Today, as a date at midnight in the application's zone (how dates are stored), by the display time zone's calendar. */
    public static function today(): CarbonImmutable
    {
        return new CarbonImmutable(CarbonImmutable::now(self::zone())->toDateString());
    }

    /** Whether the first day `$opensOn` (a date) has come in the display time zone. */
    public static function hasOpened(CarbonImmutable $opensOn): bool
    {
        return ! CarbonImmutable::now()->lessThan(self::midnightOf($opensOn));
    }

    /** Whether the last day `$closesOn` (a date) is over: true from 00:00 of the next day in the display time zone. */
    public static function hasClosed(CarbonImmutable $closesOn): bool
    {
        return ! CarbonImmutable::now()->lessThan(self::midnightOf($closesOn)->addDay());
    }

    private static function midnightOf(CarbonImmutable $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day->toDateString(), self::zone());
    }

    private static function zone(): string
    {
        return config()->string('app.display_timezone');
    }
}
