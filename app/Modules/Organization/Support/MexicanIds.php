<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

/**
 * The format of the Mexican IDs of a person, already uppercased: CURP (RENAPO), the RFC of a natural person (SAT) and the
 * NSS (IMSS).
 */
final class MexicanIds
{
    private const string STATES = 'AS|BC|BS|CC|CL|CM|CS|CH|DF|DG|GT|GR|HG|JC|MC|MN|MS|NT|NL|OC|PL|QT|QR|SP|SL|SR|TC|TS|TL|VZ|YN|ZS|NE';

    public static function validCurp(string $curp): bool
    {
        if (preg_match('/^[A-Z][AEIOUX][A-Z]{2}(\d{2})(\d{2})(\d{2})[HMX](?:'.self::STATES.')[B-DF-HJ-NP-TV-Z]{3}[A-Z\d]\d\z/', $curp, $parts) !== 1
            || ! self::validDate($parts[1], $parts[2], $parts[3])) {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < 17; $i++) {
            // RENAPO's alphabet is 0-9, A-N, Ñ, O-Z: past N every letter is worth one more than in base 36 (Ñ itself is
            // written X in a CURP).
            $sum += (intval($curp[$i], 36) + ($curp[$i] > 'N' ? 1 : 0)) * (18 - $i);
        }

        return (10 - $sum % 10) % 10 === (int) $curp[17];
    }

    public static function validRfc(string $rfc): bool
    {
        return preg_match('/^[A-ZÑ&]{4}(\d{2})(\d{2})(\d{2})[A-Z\d]{3}\z/u', $rfc, $parts) === 1
            && self::validDate($parts[1], $parts[2], $parts[3]);
    }

    /** Eleven digits, the last one the Luhn check digit of the first ten. */
    public static function validNss(string $nss): bool
    {
        if (preg_match('/^\d{11}\z/', $nss) !== 1) {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < 10; $i++) {
            $product = (int) $nss[$i] * ($i % 2 === 0 ? 1 : 2);
            $sum += intdiv($product, 10) + $product % 10;
        }

        return (10 - $sum % 10) % 10 === (int) $nss[10];
    }

    /** The gender the eleventh character of a CURP states: H, M or X. */
    public static function genderFromCurp(string $curp): ?string
    {
        return match ($curp[10] ?? '') {
            'H' => 'male',
            'M' => 'female',
            'X' => 'other',
            default => null,
        };
    }

    /** A YYMMDD that is a day; the century is not known, and either one has the same leap years but 1900. */
    private static function validDate(string $year, string $month, string $day): bool
    {
        return checkdate((int) $month, (int) $day, 2000 + (int) $year);
    }
}
