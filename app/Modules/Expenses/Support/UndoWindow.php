<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Support\BusinessDays;
use Carbon\CarbonImmutable;

/**
 * How long accounting has to undo one of its decisions (C-29), as the company sets it in Reglas › Contabilidad (`undo_days`):
 * with no limit, always; otherwise up to that many business days after the day it decided, the last one included, both
 * days of Mexico City. The setting read is the current one, not the one there was when it decided.
 */
final class UndoWindow
{
    /** The last day of Mexico City it may be undone; null without a limit. */
    public static function until(CarbonImmutable $decidedAt, ?int $days): ?CarbonImmutable
    {
        if ($days === null) {
            return null;
        }

        return BusinessDays::add(self::day($decidedAt), $days);
    }

    /** Whether it may still be undone today, in Mexico City. */
    public static function open(CarbonImmutable $decidedAt, ?int $days): bool
    {
        $until = self::until($decidedAt, $days);

        return $until === null || self::day(CarbonImmutable::now()) <= $until;
    }

    private static function day(CarbonImmutable $moment): CarbonImmutable
    {
        return CarbonImmutable::parse($moment->setTimezone(config()->string('app.display_timezone'))->toDateString());
    }
}
