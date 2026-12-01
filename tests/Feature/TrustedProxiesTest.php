<?php

declare(strict_types=1);

use App\Http\Middleware\TrustCloudflare;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

mutates(TrustCloudflare::class);

beforeEach(function (): void {
    Route::get('/__proxy-probe', fn (Request $request): array => [
        'secure' => $request->isSecure(),
        'url' => url('/admin'),
    ]);
});

it('trusts no proxy by default, so a forged X-Forwarded-Proto changes nothing', function (): void {
    expect(config()->has('trustedproxy.proxies'))->toBeTrue()
        ->and(config('trustedproxy.proxies'))->toBeNull();

    $this->get('/__proxy-probe', ['X-Forwarded-Proto' => 'https'])
        ->assertJson(['secure' => false, 'url' => 'http://localhost/admin']);
});

it('honours X-Forwarded-Proto from the configured proxies', function (string $proxies): void {
    config(['trustedproxy.proxies' => $proxies]);

    $this->get('/__proxy-probe', ['X-Forwarded-Proto' => 'https'])
        ->assertJson(['secure' => true, 'url' => 'https://localhost/admin']);
})->with([
    'every proxy' => '*',
    'a list that includes the caller' => '10.0.0.1, 127.0.0.1',
]);

it('ignores X-Forwarded-Proto from a proxy that is not in the list', function (): void {
    config(['trustedproxy.proxies' => '10.0.0.1']);

    $this->get('/__proxy-probe', ['X-Forwarded-Proto' => 'https'])
        ->assertJson(['secure' => false, 'url' => 'http://localhost/admin']);
});

describe('the address of the person behind Cloudflare', function (): void {
    beforeEach(function (): void {
        Route::get('/__ip-probe', fn (Request $request): array => ['ip' => $request->ip(), 'secure' => $request->isSecure()]);
    });

    it('takes CF-Connecting-IP when Traefik says the request came from a Cloudflare edge', function (string $edge): void {
        config(['trustedproxy.proxies' => '*']);

        $this->get('/__ip-probe', ['X-Forwarded-For' => $edge, 'X-Forwarded-Proto' => 'https', 'CF-Connecting-IP' => '203.0.113.7'])
            ->assertExactJson(['ip' => '203.0.113.7', 'secure' => true]);
    })->with(['IPv4' => '172.64.10.20', 'IPv6' => '2606:4700::1']);

    it('takes it when Cloudflare itself is the caller, with no proxy in between', function (): void {
        $this->withServerVariables(['REMOTE_ADDR' => '104.16.0.9'])
            ->get('/__ip-probe', ['CF-Connecting-IP' => '2001:db8::7'])
            ->assertJson(['ip' => '2001:db8::7']);
    });

    it('ignores a forged CF-Connecting-IP from anyone who is not Cloudflare', function (): void {
        config(['trustedproxy.proxies' => '*']);

        // Straight to the origin, past Cloudflare: Traefik reports the caller's own address.
        $this->get('/__ip-probe', ['X-Forwarded-For' => '198.51.100.4', 'CF-Connecting-IP' => '203.0.113.7'])
            ->assertJson(['ip' => '198.51.100.4']);
        // With no proxy trusted, the caller is whoever connected.
        config(['trustedproxy.proxies' => null]);
        $this->get('/__ip-probe', ['X-Forwarded-For' => '172.64.10.20', 'CF-Connecting-IP' => '203.0.113.7'])
            ->assertJson(['ip' => '127.0.0.1']);
    });

    it('ignores a CF-Connecting-IP that is not an address', function (): void {
        config(['trustedproxy.proxies' => '*']);

        $this->get('/__ip-probe', ['X-Forwarded-For' => '172.64.10.20', 'CF-Connecting-IP' => '203.0.113.7, 10.0.0.1'])
            ->assertJson(['ip' => '172.64.10.20']);
    });

    it('gives every person their own throttle bucket behind the same edge', function (): void {
        config(['trustedproxy.proxies' => '*']);
        Route::middleware('throttle:1,1')->get('/__throttle-probe', fn (): string => 'ok');

        $this->get('/__throttle-probe', ['X-Forwarded-For' => '172.64.10.20', 'CF-Connecting-IP' => '203.0.113.7'])->assertOk();
        $this->get('/__throttle-probe', ['X-Forwarded-For' => '172.64.10.20', 'CF-Connecting-IP' => '203.0.113.8'])->assertOk();
        $this->get('/__throttle-probe', ['X-Forwarded-For' => '172.64.10.20', 'CF-Connecting-IP' => '203.0.113.7'])->assertTooManyRequests();
    });
});

describe('the hosts the site answers to', function (): void {
    /** Whether a request for that host would be answered, under the hosts the app trusts in production. */
    function trustsHost(string $host): bool
    {
        $middleware = collect(app(Illuminate\Contracts\Http\Kernel::class)->getGlobalMiddleware())->contains(Illuminate\Http\Middleware\TrustHosts::class);
        Request::setTrustedHosts(app(Illuminate\Http\Middleware\TrustHosts::class)->hosts());

        try {
            return $middleware && Request::create("http://{$host}/admin")->getHost() !== '';
        } catch (Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException) {
            return false;
        } finally {
            Request::setTrustedHosts([]);
        }
    }

    it('answers its own domain and its subdomains, and the container health check', function (string $host): void {
        config(['app.url' => 'https://humetria.com']);

        expect(trustsHost($host))->toBeTrue();
    })->with(['humetria.com', 'www.humetria.com', '127.0.0.1:8080', 'localhost']);

    it('refuses any other host, so a forged one never makes the links the app builds', function (string $host): void {
        config(['app.url' => 'https://humetria.com']);

        expect(trustsHost($host))->toBeFalse();
    })->with(['evil.test', 'humetria.com.evil.test', 'evilhumetria.com']);
});

it('answers the container health check and refuses a foreign host when it runs in production', function (): void {
    config(['app.url' => 'https://humetria.com']);
    // TrustHosts stays off in tests (env testing): this request runs as the server does.
    $this->app['env'] = 'production';

    try {
        $this->get('http://127.0.0.1:8080/up')->assertOk();
        $this->get('https://humetria.com/up')->assertOk();
        $this->get('https://evil.test/up')->assertStatus(400);
    } finally {
        $this->app['env'] = 'testing';
        Request::setTrustedHosts([]);
    }
});
