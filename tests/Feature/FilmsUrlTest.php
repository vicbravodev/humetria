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
