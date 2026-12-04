<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use Inertia\Testing\AssertableInertia as Assert;

mutates(HandleInertiaRequests::class);

/**
 * The landing's films live in R2's public bucket (docs/operations/storage.md), never in the repository: every page is
 * told where, so the films and their posters come from there.
 */
test('every page is told where the films are', function () {
    config(['app.films_url' => 'https://files.example.com/films/1']);

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('filmsUrl', 'https://files.example.com/films/1'));
});

test('the error page is told where the films are too', function () {
    config(['app.films_url' => 'https://files.example.com/films/1']);

    expect(app(HandleInertiaRequests::class)->safeShare(request()))->toHaveKey('filmsUrl', 'https://files.example.com/films/1');
});

/** Without FILMS_URL, the app asks for the latest render in R2: the folder that holds every film a page names. */
test('by default the films come from the latest render folder in R2', function () {
    [$env, $server] = [$_ENV, $_SERVER];
    unset($_ENV['FILMS_URL'], $_SERVER['FILMS_URL']);
    putenv('FILMS_URL');

    try {
        expect((require config_path('app.php'))['films_url'])->toBe('https://files.humetria.com.mx/films/2');
    } finally {
        [$_ENV, $_SERVER] = [$env, $server];
        putenv('FILMS_URL=/video');
    }
});
