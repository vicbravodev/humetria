<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

/** The `person` object of the app's API. Greeted as the portal greets (resources/js/lib/attendance/punch-view.ts). */
final class AppPerson
{
    private const string TITLE = '/^(ing|lic|dr|dra|mtro|mtra|c\.p)\.?$/i';

    /** @return array{firstName: string, fullName: string} */
    public static function of(string $name): array
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];
        $first = array_find($words, fn (string $word): bool => preg_match(self::TITLE, $word) !== 1);

        return ['firstName' => $first ?? $words[0] ?? '', 'fullName' => $name];
    }
}
