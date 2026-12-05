<?php

declare(strict_types=1);

use App\Modules\Signatures\Support\AbbreviatedName;

mutates(AbbreviatedName::class);

it('keeps the initial of each word that starts with a capital', function (string $name, string $abbreviated): void {
    expect(AbbreviatedName::of($name))->toBe($abbreviated);
})->with([
    'three words' => ['Juana Pérez Ruiz', 'J. P. R.'],
    'particles do not count' => ['Víctor de la Peña', 'V. P.'],
    'an accented initial' => ['Ángel', 'Á.'],
    'double and outer spaces are ignored' => ['  Juana   Pérez  ', 'J. P.'],
    'an empty name' => ['', ''],
]);
