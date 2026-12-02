<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;

/*
 * Staging is where a change is tried before it reaches production, so it has to behave like production: HTTPS, strong
 * passwords, no destructive commands and no lazy-loading exceptions that production would not throw. Only indexing stays
 * production-only (SecurityHeadersTest). Design: docs/superpowers/specs/2026-12-01-staging-design.md, section 4.1.
 */

mutates(AppServiceProvider::class);

function applyDefaultsFor(string $environment): void
{
    app()->detectEnvironment(fn (): string => $environment);
    (fn () => $this->configureDefaults())->call(new AppServiceProvider(app()));
}

/** A link built for a request that arrived over plain HTTP, as it does behind a proxy that ends TLS. */
function linkOverPlainHttp(): string
{
    URL::setRequest(Request::create('http://humetria.test/'));

    return url('/');
}

afterEach(function (): void {
    applyDefaultsFor('testing');
});

it('behaves like production where the site is deployed', function (string $environment): void {
    applyDefaultsFor($environment);

    expect(linkOverPlainHttp())->toStartWith('https://')
        ->and(Model::preventsLazyLoading())->toBeFalse()
        ->and(Password::defaults()->toPasswordRulesString())->toContain('minlength: 12');

    expect(Artisan::call('db:wipe', ['--database' => 'missing', '--force' => true]))->toBe(1)
        ->and(Artisan::output())->toContain('prohibited');
})->with(['production', 'staging']);

it('keeps the forgiving defaults of development outside a deployed site', function (string $environment): void {
    applyDefaultsFor($environment);

    expect(linkOverPlainHttp())->toStartWith('http://')
        ->and(Model::preventsLazyLoading())->toBeTrue()
        ->and(Password::defaults()->toPasswordRulesString())->not->toContain('minlength: 12');
})->with(['local', 'testing']);

it('runs in staging the same queue supervisors as in production', function (): void {
    expect(array_keys((array) config('horizon.environments.staging')))
        ->toBe(array_keys((array) config('horizon.environments.production')));
});
