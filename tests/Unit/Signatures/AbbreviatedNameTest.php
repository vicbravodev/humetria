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

it('abbreviates a name written all in lowercase, without its particles, never leaving the signer blank', function (string $name, string $abbreviated): void {
    expect(AbbreviatedName::of($name))->toBe($abbreviated);
})->with([
    'three words' => ['juana pérez ruiz', 'J. P. R.'],
    'particles do not count' => ['víctor de la peña', 'V. P.'],
    'an accented initial' => ['ángel', 'Á.'],
]);

it('leaves out every particle of a name written all in lowercase', function (string $name, string $abbreviated): void {
    expect(AbbreviatedName::of($name))->toBe($abbreviated);
})->with([
    'del' => ['maría del río', 'M. R.'],
    'las' => ['juana de las casas', 'J. C.'],
    'los' => ['pedro de los santos', 'P. S.'],
    'y' => ['ana ruiz y gómez', 'A. R. G.'],
]);
