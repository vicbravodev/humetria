<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

/** An amount typed in pesos («15000», «1.5», «0.01») read as whole cents, never through a float. */
final class Pesos
{
    /** Up to a thousand million pesos, with up to two decimals and no thousands separators; null when it is not that. */
    public static function toCents(string $typed): ?int
    {
        if (preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/', trim($typed), $parts) !== 1) {
            return null;
        }

        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    /** Whole cents as the form shows them: «5000.50». */
    public static function fromCents(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Whole cents as a person reads them: «$4,200.50». */
    public static function text(int $cents): string
    {
        return '$'.number_format(intdiv($cents, 100)).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
