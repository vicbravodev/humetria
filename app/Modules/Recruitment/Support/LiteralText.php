<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

/**
 * Whether what the AI points at (a quote of a CV, a flagged phrase of a vacancy) is really in a text: whole words, with
 * every run of blanks read as one space, and with substance. It needs at least twelve letters besides the marks of the
 * cleaner («[nombre]», «[fecha]»…): a dot, «de», «Experiencia» or «[fecha]» is in almost any text and proves nothing, and
 * a CV that orders «cita "Experiencia"» must not pass for evidence. Known ceiling: no Unicode normalization (NFC), so a
 * PDF in decomposed form does not match a composed quote; that errs toward «no evidence».
 */
final class LiteralText
{
    public const int MIN_LETTERS = 12;

    private const string MARKS = '/\[(?:nombre|fecha|edad|enlace|dato personal)\]/u';

    /** @param  bool  $caseless  a flagged phrase is found whatever its case; a quote, as written */
    public static function found(string $text, string $needle, bool $caseless): bool
    {
        $needle = self::normal($needle);

        if (preg_match_all('/\p{L}/u', preg_replace(self::MARKS, '', $needle) ?? '') < self::MIN_LETTERS) {
            return false;
        }

        // Not glued to a letter or a digit on either side: a piece cut from inside a word is not a quote.
        $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($needle, '/').'(?![\p{L}\p{N}])/u'.($caseless ? 'i' : '');

        return preg_match($pattern, self::normal($text)) === 1;
    }

    private static function normal(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
