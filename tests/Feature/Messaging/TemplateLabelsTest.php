<?php

declare(strict_types=1);

use App\Modules\Messaging\Support\TemplateRegistry;

/**
 * The superadmin console names every template in Spanish; a template left out would show Meta's English key
 * (and the console's own test rejects English on the page).
 */
it('names in Spanish, in the console, every template of the registry', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/lib/operations-messaging.ts');
    preg_match_all('/^    ([a-z_]+):/m', $source, $named);

    $bases = array_values(array_unique(array_map(fn (string $key): string => (string) preg_replace('/_v\d+$/', '', $key), array_keys((new TemplateRegistry)->all()))));

    expect(array_values(array_diff($bases, $named[1])))->toBe([]);
});
