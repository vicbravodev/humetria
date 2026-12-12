<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use Carbon\CarbonImmutable;

/**
 * How long Gastos keeps what a person saves to ask for later (plan «Por enviar», §5, P4 and P5), counted in days of Mexico
 * City's calendar: whatever the hour of the night the cleanup runs, a day is a day. An expense the person has not changed
 * in 90 days goes, never before 7 days after the person was warned; the ones of a person who left go 30 days after the day
 * they left, never before 7 days after HR and accounting were told.
 */
final class DraftRetention
{
    /** The days an expense waits unchanged before it goes. */
    public const int KEPT_DAYS = 90;

    /** The days between a warning (to the person, or to HR and accounting) and the day it goes. */
    public const int NOTICE_DAYS = 7;

    /** The days after the person left that their expenses go. */
    public const int LEAVE_DAYS = 30;

    /**
     * The day the expense goes: its 90 days unchanged, and never before 7 days after the person was warned (one not warned
     * yet, as if warned now).
     */
    public static function prunedOn(CarbonImmutable $touchedAt, ?CarbonImmutable $warnedAt): CarbonImmutable
    {
        return max(self::day($touchedAt)->addDays(self::KEPT_DAYS), self::day($warnedAt ?? CarbonImmutable::now())->addDays(self::NOTICE_DAYS));
    }

    /**
     * The day the expenses of a person who left go: 30 days after the day they left (a day of the company's calendar), and
     * never before 7 days after HR and accounting were told. Without the day they left, from the night they were told.
     */
    public static function leftOn(?CarbonImmutable $terminatedOn, CarbonImmutable $noticedAt): CarbonImmutable
    {
        $told = self::day($noticedAt);
        $left = $terminatedOn === null ? $told : CarbonImmutable::parse($terminatedOn->toDateString(), config()->string('app.display_timezone'));

        return max($left->addDays(self::LEAVE_DAYS), $told->addDays(self::NOTICE_DAYS));
    }

    /**
     * Before when HR and accounting must have been told for the expenses of a person who left on `$terminatedOn` to go
     * today (as `leftOn` counts it), in UTC; null while 30 days have not gone by since the day they left.
     */
    public static function toldBefore(?CarbonImmutable $terminatedOn): ?CarbonImmutable
    {
        if ($terminatedOn !== null && $terminatedOn->toDateString() > self::day(CarbonImmutable::now())->subDays(self::LEAVE_DAYS)->toDateString()) {
            return null;
        }

        return self::daysAgo($terminatedOn === null ? self::LEAVE_DAYS : self::NOTICE_DAYS);
    }

    /**
     * The first moment after the day `$days` days before today in Mexico City: whatever happened before it happened that
     * many days ago or more. In UTC, as the database is asked.
     */
    public static function daysAgo(int $days): CarbonImmutable
    {
        return self::day(CarbonImmutable::now())->subDays($days - 1)->utc();
    }

    /** The day a moment falls on in Mexico City, at its start. */
    public static function day(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->setTimezone(config()->string('app.display_timezone'))->startOfDay();
    }
}
