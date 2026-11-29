<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use Illuminate\Validation\ValidationException;

/**
 * The values an application gives the fields of its version (course, instructor…): only the version's keys, each a text of
 * 1 to 120 characters once trimmed. An optional field left out stays without a value; a required one must have its value.
 */
final class ApplicationFieldValues
{
    public const int MAX = 120; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * The keys of the fields a version's definition declares, as it was saved (a draft just made has none).
     *
     * @param  array<array-key, mixed>  $definition
     * @return list<string>
     */
    public static function keysOf(array $definition): array
    {
        $fields = is_array($definition['fields'] ?? null) ? $definition['fields'] : [];
        $keys = array_map(fn (mixed $field): mixed => is_array($field) ? ($field['key'] ?? null) : null, $fields);

        return array_values(array_filter($keys, is_string(...)));
    }

    /**
     * The keys of the fields a version's definition marks as required (a definition saved before `required` has none).
     *
     * @param  array<array-key, mixed>  $definition
     * @return list<string>
     */
    public static function requiredKeysOf(array $definition): array
    {
        $fields = is_array($definition['fields'] ?? null) ? $definition['fields'] : [];
        $required = array_filter($fields, fn (mixed $field): bool => is_array($field) && ($field['required'] ?? false) === true);

        return self::keysOf(['fields' => array_values($required)]);
    }

    /**
     * @param  array<array-key, mixed>  $values  by field key
     * @param  list<string>  $keys  the fields of the version
     * @param  list<string>  $required  those of them that must have a value
     * @return array<string, string> the values, trimmed
     *
     * @throws ValidationException
     */
    public static function check(array $values, array $keys, array $required = []): array
    {
        $checked = [];
        $errors = [];
        foreach ($values as $key => $value) {
            if (! in_array($key, $keys, true)) {
                $errors['field_values'] = 'Esta versión no tiene ese campo.';

                continue;
            }

            $text = is_string($value) ? trim($value) : '';
            if ($text === '' || mb_strlen($text) > self::MAX) {
                $errors["field_values.{$key}"] = 'Cada campo lleva de 1 a '.self::MAX.' caracteres.';

                continue;
            }
            $checked[$key] = $text;
        }
        foreach ($required as $key) {
            if (! isset($checked[$key]) && ! isset($errors["field_values.{$key}"])) {
                $errors["field_values.{$key}"] = 'Este campo es obligatorio.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $checked;
    }
}
