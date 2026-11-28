<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Definition;

/**
 * Reads the untrusted pieces of a definition. resources/js/lib/survey-definition.ts reads them the same way (the same
 * trim, the same messages): keep both in step.
 */
final class Raw
{
    public const string MALFORMED = 'Formato no válido.';

    public const string EMPTY_TEXT = 'Escribe el texto.';

    public const string REPEATED_KEY = 'La llave está repetida.';

    public const string INVALID_KEY = 'La llave no es válida.';

    /** The value an «Otra» answer stores (AnswerSheet::OTHER): no option or row may be called that. */
    public const string RESERVED_TEXT = '__other__';

    /** @return array<array-key, mixed>|null */
    public static function record(mixed $value): ?array
    {
        return is_array($value) && ($value === [] || ! array_is_list($value)) ? $value : null;
    }

    /** @return list<mixed>|null */
    public static function list(mixed $value): ?array
    {
        return is_array($value) && array_is_list($value) ? $value : null;
    }

    /** The text without the spaces around it, or null when it is not a string. */
    public static function string(mixed $value): ?string
    {
        return is_string($value) ? trim($value) : null;
    }

    /** The trimmed text, or null when it is not a string or nothing is left. */
    public static function text(mixed $value): ?string
    {
        $text = self::string($value);

        return $text === null || $text === '' ? null : $text;
    }

    /** Whether the value is a key: its prefix and 8 characters in [a-z0-9]. */
    public static function isKey(mixed $value, string $prefix): bool
    {
        return is_string($value) && preg_match('/^'.$prefix.'_[a-z0-9]{8}\z/', $value) === 1;
    }

    /**
     * A list of $min to $max texts, none repeated (ignoring case and the spaces around).
     *
     * @param  array{int, int, string, string}  $limits  min, max, the message for a wrong count and the one for a repeated text
     * @param  array<string, string>  $errors
     * @return list<string>
     */
    public static function distinctTexts(mixed $value, string $path, array $limits, array &$errors): array
    {
        [$min, $max, $countMessage, $repeatedMessage] = $limits;
        $items = self::list($value);
        if ($items === null || count($items) < $min || count($items) > $max) {
            $errors[$path] = $countMessage;

            return [];
        }

        $texts = [];
        foreach ($items as $index => $item) {
            $text = self::text($item);
            if ($text === null) {
                $errors["{$path}.{$index}"] = self::EMPTY_TEXT;
            } else {
                $texts[] = $text;
            }
        }

        if (in_array(self::RESERVED_TEXT, $texts, true)) {
            $errors[$path] = 'El texto «'.self::RESERVED_TEXT.'» está reservado: usa otro.';
        }
        if (count(array_unique(array_map(mb_strtolower(...), $texts))) !== count($texts)) {
            $errors[$path] = $repeatedMessage;
        }

        return $texts;
    }
}
