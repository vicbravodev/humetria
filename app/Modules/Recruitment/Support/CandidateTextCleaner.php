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
    /** Full names before their abbreviations, and never followed by a letter: «may» is not the start of «mayores». */
    private const string MONTH = '(?:enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre' // @pest-mutate-ignore: ConcatRemoveLeft,ConcatRemoveRight,ConcatSwitchSides
        .'|ene|feb|mar|abr|may|jun|jul|ago|sept|sep|set|oct|nov|dic)(?!\p{L})\.?';

    /** A day of the month, with its ordinal if it has one: «3», «03», «1º», «1°», «1o.». */
    private const string DAY = '\b\d{1,2}(?:º|°|o\.?)?';

    /**
     * A label that says something about who the person is, at the start of a line or after a separator (tab, |, ·, comma,
     * semicolon or two spaces: a two-column CV comes out of the PDF as one line split by tabs or spaces), with its value:
     * the blanks, tab or colon after the label first («Estado civil:   casado», «Sexo:\tF»), then up to the next separator.
     * The value may hold commas («Puebla, Pue., 3 de mayo»), so a comma does not end it: better too much than too little.
     * It starts only at the edge of a run of blanks, never inside one, and takes its value word by word without giving it
     * back, so a long run is read once.
     */
    private const string PERSONAL_ATTRIBUTE = '/(?:^\h*+|(?<=[|·,;])\h*+|(?<=\t|\h\h)(?!\h))(?:[-•*·]\h*+)?' // @pest-mutate-ignore: ConcatRemoveLeft,ConcatRemoveRight,ConcatSwitchSides
        .'(?:estado\h+civil|sexo|nacionalidad|religi[oó]n|(?:lugar\h+y\h+)?(?:fecha|a[ñn]o|lugar)\h+de\h+nac(?:imiento|\.)|nacimiento)'
        .'(?!\p{L})\h*+(?::\h*+)?[^|·;\s]*+(?:[^\S\t\v][^|·;\s]++)*+(?:[^\S\t\v](?!\h))?+/imu';

    /** Each letter of a name as written without accents, and the letters it can appear as in the text. */
    private const array VARIANTS = [
        'a' => 'aáàäâ', 'e' => 'eéèëê', 'i' => 'iíìïî', 'o' => 'oóòöô', 'u' => 'uúùüû', 'n' => 'nñ', 'c' => 'cç', // @pest-mutate-ignore: RemoveArrayItem
    ];

    public function __construct(private AiAccess $ai) {}

    public function clean(string $text, string $candidateName): string
    {
        $text = mb_scrub($text, 'UTF-8');

        $text = $this->replace([self::PERSONAL_ATTRIBUTE => '[dato personal]'], $text);

        if ($text === null) {
            return '';
        }

        $text = $this->replace([
            // Links and handles go whole, before the name: «linkedin.com/in/joseperez» has the name without a word boundary.
            // Each starts only where a run of its characters starts, so a long run is scanned once.
            '/\b(?:https?:\/\/|www\.)[^\s,;()<>\[\]]+/iu' => '[enlace]',
            // A domain with a path is a link whatever its first label and case: «x.com/joseperez», «X.COM/JosePerez».
            // Without a path, only a known TLD in lowercase after a first label of two letters or more, so «ASP.NET»,
            // «S.A. de C.V.», «U.N.A.M.», «Node.js» and «a.io» are not links. Known limit: a bare domain in capitals without
            // a path («JOSEPEREZ.COM») stays as written. A stack with a slash («Node.js/Express») is taken as a link.
            // The labels are taken whole with their dot and never given back; the last one is the TLD: 2 to 24 letters right
            // before the slash, or, without a path, one of the known TLDs, which a lookbehind checks. Every lookbehind has a
            // fixed length per alternative, so the patterns compile on PCRE2 before 10.43 too (Ubuntu 24.04 ships 10.42).
            '/(?<![\w.-])(?:[\w-]++\.)++[a-z]{2,24}+\/[^\s,;()<>\[\]]*/iu' => '[enlace]',
            '/(?<![\w.-])[\w-]{2,}+(?:\.[\w-]++)*+(?<=\.com|\.mx|\.net|\.org|\.io|\.dev|\.me|\.co|\.app|\.page|\.site|\.tech|\.xyz|\.info|\.ai|\.es|\.ar|\.cl|\.pe|\.us)/u' => '[enlace]',
            '/(?<![\w.+-])[\w.+-]*@[\w.-]+/u' => '[enlace]',
            // Possessive spaces (`\s*+`): a long run of blanks after a month is read once, never given back piece by piece.
            '/'.self::DAY.'\s*+(?:(?:de|[\/.-])\s*+)?'.self::MONTH.'\s*+(?:(?:,|del?|[\/.-])\s*+)?\d{4}\b/iu' => '[fecha]',
            '/(?<!\p{L})'.self::MONTH.'\s*+'.self::DAY.'\s*+,?\s*+\d{4}\b/iu' => '[fecha]',
            '/\b\d{1,2}[\/.-]\d{1,2}[\/.-](?:\d{4}|\d{2})\b/u' => '[fecha]',
            '/\b\d{4}[\/.-]\d{1,2}[\/.-]\d{1,2}\b/u' => '[fecha]',
            '/\bedad\b\h*:?\h*\d{1,3}(?:\h+a[ñn]os)?/iu' => '[edad]',
            // «10 años de experiencia» is a duration, not an age; other durations («5 años en el puesto») go too.
            '/\b\d{1,3}\h+a[ñn]os\b(?!\h+de\h+experiencia)/iu' => '[edad]',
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
