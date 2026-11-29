<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Whole cents written as pesos, the one way the app writes money (docs/design-system/design-system.md, «Montos»): «$7,968.28» in a table
 * cell (its header says «(MXN)»), «$12,840.00 MXN» anywhere else, «1234.50» in a CSV. Always two decimals; a negative
 * amount is «-$1,234.50». Only for text: every sum is done in cents, never through a float.
 */
final class Mxn
{
    /** «$7,968.28»: a table cell, whose column header carries the code. */
    public static function text(int $cents): string
    {
        $absolute = abs($cents);

        return ($cents < 0 ? '-' : '').'$'.number_format(intdiv($absolute, 100)).'.'.self::centavos($absolute);
    }

    /** «$12,840.00 MXN», with a non-breaking space: a total, a card, a notice, an email, running text. */
    public static function withCode(int $cents): string
    {
        return self::text($cents)."\u{A0}MXN";
    }

    /** «1234.50», «-1234.50»: a CSV cell, which a symbol would turn into text and a thousands comma would split. */
    public static function plain(int $cents): string
    {
        $absolute = abs($cents);

        return ($cents < 0 ? '-' : '').intdiv($absolute, 100).'.'.self::centavos($absolute);
    }

    private static function centavos(int $absolute): string
    {
        return str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}
