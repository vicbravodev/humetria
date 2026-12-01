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

// Bottom corners hold the guided-demo pill, the sidebar footer and the portal's action bar: the mark goes top center, below
// the notch, hidden from screen readers (it is only visual) and from printed reports.
it('keeps the mark out of the way: top center, clear of the notch, unannounced and unprinted', function (): void {
    app()->detectEnvironment(fn (): string => 'staging');

    $this->get('/')->assertOk()
        ->assertSee('aria-hidden="true"', false)
        ->assertSee('top-[max(0.25rem,env(safe-area-inset-top))]', false)
        ->assertSee('left-1/2', false)->assertSee('-translate-x-1/2', false)
        ->assertSee('print:hidden', false)
        ->assertDontSee('bottom-2 left-2', false);
});

