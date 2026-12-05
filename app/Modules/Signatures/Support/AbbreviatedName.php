<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

/** A name as the public page of an acta shows it: the initial of each word that starts with a capital («Víctor de la Peña» → «V. P.»). */
final class AbbreviatedName
{
    public static function of(string $name): string
    {
        preg_match_all('/(?<!\S)\p{Lu}/u', $name, $initials);

        return implode(' ', array_map(fn (string $initial): string => $initial.'.', $initials[0]));
    }
}
