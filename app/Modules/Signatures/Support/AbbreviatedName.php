<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

/**
 * A name as the public page of an acta shows it: the initial of each word that starts with a capital («Víctor de la Peña» →
 * «V. P.»). A name written all in lowercase has no capitals to go by: then each word but its particles («víctor de la peña» →
 * «V. P.»).
 */
final class AbbreviatedName
{
    private const array PARTICLES = ['de', 'del', 'la', 'las', 'los', 'y'];

    public static function of(string $name): string
    {
        preg_match_all('/(?<!\S)\p{Lu}/u', $name, $initials);

        if ($initials[0] === []) {
            $words = array_diff(preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [], self::PARTICLES);
            $initials[0] = array_map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)), $words);
        }

        return implode(' ', array_map(fn (string $initial): string => $initial.'.', $initials[0]));
    }
}
