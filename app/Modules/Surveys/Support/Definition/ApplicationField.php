<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Definition;

/**
 * A field each application fills in (course, instructor, client company…), up to 5 per version. A required one must have
 * its value when the application is made; a definition saved before `required` existed reads it as false.
 */
final readonly class ApplicationField
{
    public const int MAX = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(public string $key, public string $label, public bool $required = false) {}

    /**
     * The field at $path, or null (with its errors added) when it does not hold.
     *
     * @param  array<string, string>  $errors
     */
    public static function parse(mixed $value, string $path, array &$errors): ?self
    {
        $raw = Raw::record($value);
        if ($raw === null) {
            $errors[$path] = Raw::MALFORMED;

            return null;
        }

        $key = $raw['key'] ?? null;
        $label = Raw::text($raw['label'] ?? null);
        $required = $raw['required'] ?? false;
        if (! Raw::isKey($key, 'f')) {
            $errors["{$path}.key"] = Raw::INVALID_KEY;
        }
        if ($label === null) {
            $errors["{$path}.label"] = Raw::EMPTY_TEXT;
        }
        if (! is_bool($required)) {
            $errors["{$path}.required"] = Raw::MALFORMED;
        }

        return is_string($key) && Raw::isKey($key, 'f') && $label !== null && is_bool($required) ? new self($key, $label, $required) : null;
    }

    /** @return array{key: string, label: string, required: bool} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'required' => $this->required];
    }
}
