<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

/**
 * Whether what the AI points at is really in a text: whole words (no letter or digit glued on either side), with every
 * run of blanks read as one space; the marks of the cleaner («[nombre]», «[fecha]»…) are no words.
 *
 * - A quote of a CV is evidence only with substance, twelve letters or more besides the marks, as written: a dot, «de»,
 *   «Experiencia» or «[fecha]» is in almost any CV and proves nothing, and a CV that orders «cita "Experiencia"» must
 *   not pass for evidence.
 * - A flagged phrase of a vacancy needs only a letter, in any case: «mujer», «casado» or «Solo hombres» discriminate
 *   (LFT 133) however short.
 *
 * Known ceiling: no Unicode normalization (NFC), so a PDF in decomposed form does not match a composed quote; that errs
 * toward «no evidence».
 */
final class LiteralText
{
    public const int QUOTE_MIN_LETTERS = 12; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const string MARKS = '/\[(?:nombre|fecha|edad|enlace|dato personal)\]/u';

    /** A quote of a CV, as written, with twelve letters or more. */
    public static function quoted(string $text, string $quote): bool
    {
        return self::found($text, $quote, self::QUOTE_MIN_LETTERS, caseless: false);
    }

    /** A flagged phrase of a vacancy, whatever its case, with a letter at least. */
    public static function mentioned(string $text, string $phrase): bool
    {
        return self::found($text, $phrase, 1, caseless: true);
    }

    private static function found(string $text, string $needle, int $minLetters, bool $caseless): bool
    {
        $needle = self::normal($needle);

        if (preg_match_all('/\p{L}/u', preg_replace(self::MARKS, '', $needle) ?? '') < $minLetters) {
            return false;
        }

        $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($needle, '/').'(?![\p{L}\p{N}])/u'.($caseless ? 'i' : '');

        return preg_match($pattern, self::normal($text)) === 1;
    }

    private static function normal(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
