<?php

declare(strict_types=1);

namespace App\Modules\Compensation\Support;

use App\Modules\Compensation\Enums\PayGroup;
use App\Modules\Compensation\Enums\RaiseUnit;
use App\Modules\Compensation\Enums\ScenarioSource;
use App\Modules\Compensation\Models\Scenario;
use App\Support\Mxn;

/**
 * What a scenario raises, in words: "4 % sindicalizados · 2.5 % confianza", or one raise for both when the trusted copy it. An
 * average payroll has one group, and only that one is named: "6 % sindicalizados".
 */
final class RaiseText
{
    /** «$608.00 al mes a sindicalizados y confianza»: inside a table, whose header says the currency. */
    public static function of(Scenario $scenario): string
    {
        return self::write($scenario, false);
    }

    /** «$608.00 MXN al mes a sindicalizados y confianza»: outside a table (a card, a subtitle, a step of the report). */
    public static function withCode(Scenario $scenario): string
    {
        return self::write($scenario, true);
    }

    private static function write(Scenario $scenario, bool $code): string
    {
        if ($scenario->source === ScenarioSource::Average) {
            return self::ofAverage($scenario, $code);
        }

        $unionized = self::value($scenario, $scenario->group_changes['unionized'] ?? 0, $code);
        $trusted = $scenario->group_changes['trusted'] ?? null;
        $amount = $scenario->raise_unit === RaiseUnit::Amount;

        if ($trusted === null) {
            return $amount ? "{$unionized} a sindicalizados y confianza" : "{$unionized} sindicalizados y confianza";
        }

        $other = self::value($scenario, $trusted, $code);

        return $amount ? "{$unionized} a sindicalizados · {$other} a confianza" : "{$unionized} sindicalizados · {$other} confianza";
    }

    private static function ofAverage(Scenario $scenario, bool $code): string
    {
        $trusted = $scenario->average_group === PayGroup::Trusted;
        $raise = self::value($scenario, $scenario->group_changes[$trusted ? 'trusted' : 'unionized'] ?? 0, $code);
        $group = $trusted ? 'confianza' : 'sindicalizados';

        return $scenario->raise_unit === RaiseUnit::Amount ? "{$raise} a {$group}" : "{$raise} {$group}";
    }

    /** "4 %", "$608.00 al mes" or, with the code, "$608.00 MXN al mes". */
    private static function value(Scenario $scenario, int $value, bool $code): string
    {
        if ($scenario->raise_unit !== RaiseUnit::Amount) {
            return PercentBasisPoints::format($value).' %';
        }

        return ($code ? Mxn::withCode($value) : Mxn::text($value)).' al mes';
    }
}
