<?php

declare(strict_types=1);

/*
 * Staging looks exactly like production, so every page it serves carries a small «Staging» mark: nobody mistakes the tab
 * for the real site. It is painted by Blade, outside React, so no Inertia prop or SSR golden file changes.
 */

it('marks every page staging serves', function (string $uri): void {
    app()->detectEnvironment(fn (): string => 'staging');

    $this->get($uri)->assertOk()->assertSee('data-environment-mark', false)->assertSee('Staging');
})->with(['/', '/admin/login']);

it('leaves the pages of every other environment unmarked', function (string $environment): void {
    app()->detectEnvironment(fn (): string => $environment);

    $this->get('/')->assertOk()->assertDontSee('data-environment-mark', false);
})->with(['production', 'local', 'testing']);
