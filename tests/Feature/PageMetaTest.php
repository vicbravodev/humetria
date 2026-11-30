<?php

declare(strict_types=1);

use App\Http\PageSeo;
use App\Models\User;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

it('hands each public page its seo, built from the configured url', function (string $url, string $component, string $route): void {
    config(['app.url' => 'https://humetria.example']);

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component($component)->where('seo', PageSeo::for($route)));
})->with([['/', 'landing', 'home'], ['/privacy-notice', 'privacy-notice', 'privacy-notice']]);

it('declares the canonical without the query of the visit', function (): void {
    config(['app.url' => 'https://humetria.example']);

    $this->get('/?utm_source=x&gclid=y', ['Host' => 'other.example'])
        ->assertInertia(fn (Assert $page) => $page->where('seo.canonical', 'https://humetria.example/'));
});

/*
 * The document PHP prints. SSR is off unless a test turns it on (phpunit.xml), so the tags come from the fallback.
 */

/** @return DOMXPath the head and body of a printed document */
function xpathOf(string $html): DOMXPath
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($dom);
}

function headValue(DOMXPath $xpath, string $query, string $attribute = 'content'): ?string
{
    $nodes = $xpath->query($query);

    return $nodes !== false && $nodes->length === 1 ? $nodes->item(0)?->getAttribute($attribute) : null;
}

it('prints the title, description, canonical, Open Graph and Twitter tags of the home', function (): void {
    config(['app.url' => 'https://humetria.example']);
    $seo = PageSeo::for('home');

    $xpath = xpathOf($this->get('/')->assertOk()->getContent());

    expect($xpath->query('//head/title')->length)->toBe(1)
        ->and($xpath->query('//head/title')->item(0)->textContent)->toBe($seo['title'])->toStartWith($seo['siteName'])
        ->and(headValue($xpath, '//head/meta[@name="description"]'))->toBe($seo['description'])
        ->and(headValue($xpath, '//head/link[@rel="canonical"]', 'href'))->toBe('https://humetria.example/')
        ->and(headValue($xpath, '//head/meta[@property="og:url"]'))->toBe('https://humetria.example/')
        ->and(headValue($xpath, '//head/meta[@property="og:type"]'))->toBe('website')
        ->and(headValue($xpath, '//head/meta[@property="og:locale"]'))->toBe('es_MX')
        ->and(headValue($xpath, '//head/meta[@property="og:title"]'))->toBe($seo['title'])
        ->and(headValue($xpath, '//head/meta[@property="og:image"]'))->toBe('https://humetria.example/og-v1.png')
        ->and(headValue($xpath, '//head/meta[@property="og:image:width"]'))->toBe('1200')
        ->and(headValue($xpath, '//head/meta[@property="og:image:height"]'))->toBe('630')
        ->and(headValue($xpath, '//head/meta[@property="og:image:alt"]'))->toBe($seo['image']['alt'])
        ->and(headValue($xpath, '//head/meta[@name="twitter:card"]'))->toBe('summary_large_image')
        ->and(headValue($xpath, '//head/meta[@name="twitter:title"]'))->toBe($seo['title'])
        ->and(headValue($xpath, '//head/meta[@name="twitter:image"]'))->toBe('https://humetria.example/og-v1.png');
});

it('prints one JSON-LD block, with the nonce of the policy and valid JSON', function (): void {
    $response = $this->get('/')->assertOk();
    $xpath = xpathOf($response->getContent());
    $blocks = $xpath->query('//head/script[@type="application/ld+json"]');

    expect($blocks->length)->toBe(1)
        ->and(data_get(json_decode($blocks->item(0)->textContent, true, flags: JSON_THROW_ON_ERROR), '@graph.*.@type'))->toBe(['Organization', 'WebSite'])
        ->and($blocks->item(0)->getAttribute('nonce'))->not->toBe('')
        ->and($response->headers->get('Content-Security-Policy'))->toContain("'nonce-".$blocks->item(0)->getAttribute('nonce')."'");
});

it('keeps the declared canonical when the visit carries a query or comes by another host', function (): void {
    config(['app.url' => 'https://humetria.example']);

    $xpath = xpathOf($this->get('/privacy-notice?utm_source=x', ['Host' => 'other.example'])->assertOk()->getContent());

    expect(headValue($xpath, '//head/link[@rel="canonical"]', 'href'))->toBe('https://humetria.example/privacy-notice')
        ->and(headValue($xpath, '//head/meta[@property="og:url"]'))->toBe('https://humetria.example/privacy-notice');
});

it('describes the revision of the app outside the tags the client manages', function (): void {
    config(['app.revision' => 'abc1234']);

    $xpath = xpathOf($this->get('/')->getContent());

    expect(headValue($xpath, '//head/meta[@name="app-revision"]'))->toBe('abc1234')
        ->and($xpath->query('//head/meta[@name="app-revision"][@data-inertia]')->length)->toBe(0);
});

it('has an unknown revision unless the deployment sets one', function (): void {
    expect(config('app.revision'))->toBe('unknown');
});

it('prints the same tags when the visitor is signed in and Node is not asked', function (): void {
    $xpath = xpathOf($this->actingAs(User::factory()->create())->get('/')->assertOk()->getContent());

    expect($xpath->query('//head/link[@rel="canonical"]')->length)->toBe(1)
        ->and($xpath->query('//head/meta[@name="description"]')->length)->toBe(1);
});

describe('with Node', function (): void {
    beforeEach(function (): void {
        config(['inertia.ssr.enabled' => true, 'inertia.ssr.ensure_bundle_exists' => false]);
    });

    it('leaves the fallback out when Node answers, so its head is the only one', function (): void {
        Http::fake(['http://127.0.0.1:13714/render' => Http::response([
            'head' => ['<title data-inertia="">Desde Node</title>', '<meta data-inertia="description" name="description" content="Desde Node">'],
            'body' => '<div id="app"></div>',
        ])]);

        $xpath = xpathOf($this->get('/')->assertOk()->getContent());

        expect($xpath->query('//head/title')->length)->toBe(1)
            ->and($xpath->query('//head/title')->item(0)->textContent)->toBe('Desde Node')
            ->and($xpath->query('//head/meta[@name="description"]')->length)->toBe(1)
            ->and($xpath->query('//head/link[@rel="canonical"]')->length)->toBe(0)
            ->and($xpath->query('//head/script[@type="application/ld+json"]')->length)->toBe(0);
    });

    it('prints the fallback when Node fails', function (): void {
        Http::fake(['http://127.0.0.1:13714/render' => Http::response(['error' => 'boom', 'type' => 'render'], 500)]);

        $xpath = xpathOf($this->get('/')->assertOk()->getContent());

        expect($xpath->query('//head/title')->length)->toBe(1)
            ->and($xpath->query('//head/link[@rel="canonical"]')->length)->toBe(1)
            ->and(headValue($xpath, '//head/meta[@property="og:title"]'))->toBe(PageSeo::for('home')['title']);
    });

    it('prints the fallback when Node does not answer', function (): void {
        Http::fake(['http://127.0.0.1:13714/render' => fn (): never => throw new ConnectionException('refused')]);

        $xpath = xpathOf($this->get('/')->assertOk()->getContent());

        expect($xpath->query('//head/link[@rel="canonical"]')->length)->toBe(1)
            ->and($xpath->query('//head/script[@type="application/ld+json"]')->length)->toBe(1);
    });
});

it('prints no tags of a public page in the login, in an error page or in a page without seo', function (string $url): void {
    $response = $this->get($url);
    $html = $response->getContent();

    expect($html)->not->toContain('og:title')
        ->not->toContain('rel="canonical"')
        ->not->toContain('application/ld+json');
})->with(['/admin/login', '/this-page-does-not-exist']);

it('keeps the plain title in a page without seo', function (): void {
    $xpath = xpathOf($this->get('/admin/login')->getContent());

    expect($xpath->query('//head/title')->length)->toBe(1)
        ->and($xpath->query('//head/meta[@name="description"]')->length)->toBe(0);
});
it('has a share image of 1200 by 630 and the logo of the organization', function (): void {
    [$width, $height] = getimagesize(public_path('og-v1.png'));

    expect([$width, $height])->toBe([1200, 630])
        ->and(file_exists(public_path('app-icon-512.png')))->toBeTrue();
});

it('keeps in its source template the command that captures the share image', function (): void {
    $source = (string) file_get_contents(base_path('docs/design-system/og/og-v1.html'));

    expect($source)->toContain('npx playwright screenshot --viewport-size=1200,630')->toContain('public/og-v1.png');
});

it('is routes/web.php, and nothing else, that asks PageSeo for the tags', function (): void {
    $callers = [];

    foreach (['app', 'routes', 'resources/views'] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory))) as $file) {
            if ($file->isFile() && str_contains((string) file_get_contents($file->getPathname()), 'PageSeo::for(')) {
                $callers[] = str_replace(base_path().'/', '', $file->getPathname());
            }
        }
    }

    $callers = array_values(array_filter($callers, fn (string $path): bool => $path !== 'app/Http/PageSeo.php'));

    expect($callers)->toBe(['routes/web.php']);
});

it('links the manifest of its company only in the person\'s pages', function (): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    resolve(CompanyModules::class)->syncPlan($tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));

    foreach (['/me/acme', '/me/acme/punch'] as $url) {
        $xpath = xpathOf($this->get($url)->assertOk()->getContent());

        expect(headValue($xpath, '//head/link[@rel="manifest"]', 'href'))->toEndWith('/me/acme/manifest.webmanifest');
    }

    foreach (['/', '/privacy-notice', '/a/acme/kiosk', '/me/no-existe'] as $url) {
        expect($this->get($url)->getContent())->not->toContain('rel="manifest"');
    }

    expect($this->actingAs(User::factory()->create())->get('/admin/login')->getContent())->not->toContain('rel="manifest"');
});

it('colors the phone\'s status bar like the page, light and dark, only in the person\'s pages', function (): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    resolve(CompanyModules::class)->syncPlan($tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));

    $xpath = xpathOf($this->get('/me/acme/punch')->assertOk()->getContent());

    expect(headValue($xpath, '//head/meta[@name="theme-color"][@media="(prefers-color-scheme: light)"]'))->toBe('#fbfdfc')
        ->and(headValue($xpath, '//head/meta[@name="theme-color"][@media="(prefers-color-scheme: dark)"]'))->toBe('#0f1716');

    foreach (['/', '/privacy-notice', '/me/no-existe'] as $url) {
        expect($this->get($url)->getContent())->not->toContain('name="theme-color"');
    }
});

it('wears the company\'s app icon and short name in the person\'s pages, its shell and its panel, and Humetría\'s elsewhere', function (): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme', 'app_short_name' => 'Acme']);
    $tenant->forceFill(['app_icon_path' => "icons/{$tenant->id}/a1b2"])->save();
    resolve(CompanyModules::class)->syncPlan($tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));
    $url = fn (string $file): string => Illuminate\Support\Facades\Storage::disk('public')->url("icons/{$tenant->id}/a1b2/{$file}");
    $icons = fn (DOMXPath $xpath): array => [
        collect($xpath->query('//head/link[@rel="icon"]'))->map(fn (DOMElement $link): string => $link->getAttribute('href'))->all(),
        headValue($xpath, '//head/link[@rel="apple-touch-icon"]', 'href'),
    ];

    foreach (['/me/acme', '/me/acme/offline'] as $page) {
        $xpath = xpathOf((string) $this->get($page)->assertOk()->getContent());

        expect($icons($xpath))->toBe([[$url('favicon-32.png'), $url('favicon-48.png')], $url('apple-180.png')], $page)
            ->and(headValue($xpath, '//head/meta[@name="apple-mobile-web-app-title"]'))->toBe('Acme');
    }

    // The icon a push notice wears: named by the shell the service worker keeps, never asked of the network.
    expect(headValue(xpathOf((string) $this->get('/me/acme/offline')->getContent()), '//head/meta[@name="notice-icon"]'))->toBe($url('any-192.png'));
    $plain = Tenant::factory()->create(['slug' => 'boreal']);
    resolve(CompanyModules::class)->syncPlan($plain->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));
    expect(headValue(xpathOf((string) $this->get('/me/boreal/offline')->assertOk()->getContent()), '//head/meta[@name="notice-icon"]'))->toBe('/app-icon-192.png');

    $this->actingAs(ownerOf($tenant));

    expect($icons(xpathOf((string) $this->get('/admin/acme')->assertOk()->getContent())))->toBe([[$url('favicon-32.png'), $url('favicon-48.png')], $url('apple-180.png')]);
    expect($icons(xpathOf((string) $this->get('/privacy-notice')->assertOk()->getContent())))->toBe([['/favicon.ico', '/favicon.svg', '/favicon-32.png'], '/apple-touch-icon-180.png']);
});

it('names the app on an iPhone\'s home screen with the short name of its manifest, only in the person\'s pages', function (): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']);
    resolve(CompanyModules::class)->syncPlan($tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));
    $short = $this->get('/me/acme/manifest.webmanifest')->json('short_name');

    foreach (['/me/acme', '/me/acme/punch', '/me/acme/offline'] as $url) {
        expect(headValue(xpathOf($this->get($url)->assertOk()->getContent()), '//head/meta[@name="apple-mobile-web-app-title"]'))->toBe($short)->toBe('Acme Industr');
    }

    foreach (['/', '/privacy-notice', '/a/acme/kiosk', '/me/no-existe'] as $url) {
        expect($this->get($url)->getContent())->not->toContain('apple-mobile-web-app-title');
    }
});

it('tells the person\'s pages the worker is switched off', function (): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    resolve(CompanyModules::class)->syncPlan($tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));

    expect(xpathOf($this->get('/me/acme')->assertOk()->getContent())->query('//head/meta[@name="pwa-sw-kill"]')->length)->toBe(0);

    config(['worker_access.pwa_sw_kill' => true]);

    foreach (['/me/acme', '/me/acme/punch'] as $url) {
        expect(headValue(xpathOf($this->get($url)->assertOk()->getContent()), '//head/meta[@name="pwa-sw-kill"]'))->toBe('1');
    }

    expect($this->get('/')->getContent())->not->toContain('pwa-sw-kill');
});
