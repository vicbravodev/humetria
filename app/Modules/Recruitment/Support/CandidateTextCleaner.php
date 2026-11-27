<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Assistant\Contracts\AiAccess;

/**
 * Takes out of a candidate's text what identifies the person or could be used to discriminate, before any AI reads it:
 * what Humi already masks (email, CURP, RFC, NSS, phones), then the candidate's name in any spelling, full dates (a birth
 * date), explicit ages, and the lines on marital status, sex, nationality, religion and date of birth. Years alone stay:
 * «2018 – 2022» is the work history the AI needs. If a step fails, it returns nothing rather than the uncleaned text.
 */
final readonly class CandidateTextCleaner
{
    private const string MONTHS = 'enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre';

    /** Each letter of a name as written without accents, and the letters it can appear as in the text. */
    private const array VARIANTS = [
        'a' => 'aáàäâ', 'e' => 'eéèëê', 'i' => 'iíìïî', 'o' => 'oóòöô', 'u' => 'uúùüû', 'n' => 'nñ', 'c' => 'cç',
    ];

    public function __construct(private AiAccess $ai) {}

    public function clean(string $text, string $candidateName): string
    {
        $text = mb_scrub($text, 'UTF-8');

        $text = $this->replace([
            '/^\h*[-•*·]?\h*(?:estado civil|sexo|nacionalidad|religi[oó]n|fecha de nacimiento)\b.*$/imu' => '[dato personal]',
        ], $text);

        if ($text === null) {
            return '';
        }

        $text = $this->replace([
            '/\b\d{1,2}\s+(?:de\s+)?(?:'.self::MONTHS.')\s+(?:de(?:l)?\s+)?\d{4}\b/iu' => '[fecha]',
            '/\b\d{1,2}[\/.-]\d{1,2}[\/.-](?:\d{4}|\d{2})\b/u' => '[fecha]',
            '/\b\d{4}-\d{1,2}-\d{1,2}\b/u' => '[fecha]',
            '/\bedad\b\h*:?\h*\d{1,3}(?:\h+años)?/iu' => '[edad]',
            // «10 años de experiencia» is a duration, not an age; other durations («5 años en el puesto») go too.
            '/\b\d{1,3}\h+años\b(?!\h+de\h+experiencia)/iu' => '[edad]',
            ...$this->namePatterns($candidateName),
        ], $this->ai->redact($text));

        return $text ?? '';
    }

    /**
     * The full name first, so it becomes one `[nombre]`, then each part of three letters or more, longest first. Accents
     * and case do not matter, and a letter may come decomposed (an «e» followed by its accent as a separate mark).
     *
     * @return array<string, string>
     */
    private function namePatterns(string $candidateName): array
    {
        $parts = preg_split('/[^\p{L}]+/u', $this->withoutAccents($candidateName), flags: PREG_SPLIT_NO_EMPTY);

        if ($parts === false || $parts === []) {
            return [];
        }

        $long = array_filter($parts, fn (string $part): bool => mb_strlen($part) >= 3);
        usort($long, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        $patterns = ['/(?<!\p{L})'.implode('\s+', array_map($this->letters(...), $parts)).'(?![\p{L}\p{M}])/iu' => '[nombre]'];

        foreach ($long as $part) {
            $patterns['/(?<!\p{L})'.$this->letters($part).'(?![\p{L}\p{M}])/iu'] = '[nombre]';
        }

        return $patterns;
    }

    private function letters(string $part): string
    {
        $pattern = '';

        foreach (mb_str_split($part) as $letter) {
            $variants = self::VARIANTS[$letter] ?? null;
            $pattern .= ($variants === null ? preg_quote($letter, '/') : "[{$variants}]").'\p{M}*';
        }

        return $pattern;
    }

    private function withoutAccents(string $name): string
    {
        $plain = preg_replace('/\p{M}/u', '', mb_strtolower(mb_scrub($name, 'UTF-8'))) ?? '';

        foreach (self::VARIANTS as $letter => $variants) {
            $plain = str_replace(mb_str_split(mb_substr($variants, 1)), $letter, $plain);
        }

        return $plain;
    }

    /** @param  array<string, string>  $replacements */
    private function replace(array $replacements, string $text): ?string
    {
        return preg_replace(array_keys($replacements), array_values($replacements), $text);
    }
}
