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

    /** An amount of a CFDI («862.068960», «72.1605», «2000») as whole millionths, with up to 12 digits and 6 decimals; null when it is not one. */
    public static function toMillionths(string $written): ?int
    {
        if (preg_match('/^(\d{1,12})(?:\.(\d{1,6}))?$/', trim($written), $parts) !== 1) {
            return null;
        }

        return (int) $parts[1] * 1_000_000 + (int) str_pad($parts[2] ?? '', 6, '0');
    }

    /** Millionths of a peso to the cent, half up (a CFDI rounds so, Anexo 20, Apéndice 7). */
    public static function centsOf(int $millionths): int
    {
        return intdiv($millionths + 5_000, 10_000);
    }
}
