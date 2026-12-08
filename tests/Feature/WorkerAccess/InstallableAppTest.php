<?php

declare(strict_types=1);

use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Http\Controllers\InstallableAppController;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

mutates(InstallableAppController::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']);
    workIn($this->tenant);
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));
});

describe('the manifest', function (): void {
    it('is the company\'s own: Marcar opens from the icon, inside the person\'s pages', function (): void {
        $response = $this->get(route('worker.app.manifest', 'acme'))->assertOk();

        expect($response->headers->get('Content-Type'))->toStartWith('application/manifest+json')
            ->and($response->json('id'))->toBe('/me/acme/punch')
            ->and($response->json('scope'))->toBe('/me/acme')
            ->and($response->json('start_url'))->toBe('/me/acme/punch')
            ->and($response->json('name'))->toBe('Acme Industrial')
            ->and($response->json('short_name'))->toBe('Acme Industr')
            ->and($response->json('lang'))->toBe('es-MX')
            ->and($response->json('dir'))->toBe('ltr')
            ->and($response->json('display'))->toBe('standalone')
            ->and($response->json('background_color'))->toBe('#FBFDFC')
            ->and($response->json('theme_color'))->toBe('#FBFDFC');
    });

    it('offers Marcar, Mi semana and Mi portal on a long press of the icon, with the registro de jornada', function (): void {
        $response = $this->get(route('worker.app.manifest', 'acme'))->assertOk();

        expect($response->json('shortcuts'))->toBe([
            ['name' => 'Marcar', 'url' => '/me/acme/punch'],
            ['name' => 'Mi semana', 'url' => '/me/acme/week'],
            ['name' => 'Mi portal', 'url' => '/me/acme'],
        ]);
    });

    it('opens every shortcut and the icon\'s page for the person of the session: «Mi portal» lands on Marcar, the Inicio', function (): void {
        $ana = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
        enteredAs($ana->id);
        $manifest = $this->get(route('worker.app.manifest', 'acme'))->json();

        foreach ([$manifest['start_url'], ...array_column($manifest['shortcuts'], 'url')] as $url) {
            $this->followingRedirects()->get($url)->assertOk();
        }

        $this->get('/me/acme')->assertRedirect(route('attendance.device.punch.show', 'acme'));
    });

    it('offers no shortcut without the registro de jornada: the icon already opens the only page there is', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));

        expect($this->get(route('worker.app.manifest', 'acme'))->json())->not->toHaveKey('shortcuts');
    });

    it('opens the person\'s start when the company has no registro de jornada, where Marcar would answer 404', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));

        $response = $this->get(route('worker.app.manifest', 'acme'))->assertOk();

        expect($response->json('start_url'))->toBe('/me/acme')
            ->and($response->json('id'))->toBe('/me/acme/punch');
    });

    it('lists four icons and every file exists', function (): void {
        $icons = $this->get(route('worker.app.manifest', 'acme'))->json('icons');

        expect($icons)->toHaveCount(4)
            ->and(collect($icons)->pluck('purpose')->all())->toBe(['any', 'any', 'any', 'maskable']);

        foreach ($icons as $icon) {
            expect(public_path(ltrim((string) $icon['src'], '/')))->toBeFile();
        }
    });

    it('tells two companies apart by name and by address', function (): void {
        $other = Tenant::factory()->create(['trade_name' => 'Boreal', 'slug' => 'boreal']);
        resolve(CompanyModules::class)->syncPlan($other->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));

        $mine = $this->get(route('worker.app.manifest', 'acme'))->json();
        $theirs = $this->get(route('worker.app.manifest', 'boreal'))->json();

        expect($theirs['name'])->toBe('Boreal')
            ->and($theirs['scope'])->toBe('/me/boreal')
            ->and($theirs['start_url'])->toBe('/me/boreal/punch')
            ->and($mine['name'])->toBe('Acme Industrial')
            ->and($mine['scope'])->toBe('/me/acme');
    });

    it('carries nothing of anyone: no cookie in, no cookie out, the same for a person with a session', function (): void {
        $visitor = $this->get(route('worker.app.manifest', 'acme'))->assertOk()->assertHeaderMissing('Set-Cookie');
        $withSession = $this->withCookie(config()->string('session.cookie'), 'a-session-id')->get(route('worker.app.manifest', 'acme'))
            ->assertOk()->assertHeaderMissing('Set-Cookie');

        expect($withSession->getContent())->toBe($visitor->getContent())
            ->and($visitor->getContent())->not->toContain('Ana');
    });

    it('answers the same 404 for a company that does not exist and for a blocked one', function (): void {
        Tenant::factory()->create(['slug' => 'blocked', ...suspension()]);

        $this->get(route('worker.app.manifest', 'nadie'))->assertNotFound();
        $this->get(route('worker.app.manifest', 'blocked'))->assertNotFound();
    });
});

/** The compiled worker the build wrote (`npm run build:sw`). */
function compiledWorker(): string
{
    return (string) file_get_contents(public_path('build/pwa/sw.js'));
}

describe('the service worker', function (): void {
    it('is the compiled file, served from the scope it covers, never cached by the browser', function (): void {
        $response = $this->get(route('worker.app.sw', 'acme'))->assertOk();

        expect($response->headers->get('Content-Type'))->toStartWith('text/javascript')
            ->and($response->headers->get('Cache-Control'))->toContain('no-cache')
            ->and($response->headers->get('Service-Worker-Allowed'))->toBe('/me/acme')
            ->and($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
            ->and($response->headers->get('Content-Security-Policy'))->not->toBeNull()
            ->and($response->getContent())->toBe(compiledWorker());
    });

    it('is one classic file: an import or an export would never activate it from /me/{slug}/sw.js', function (): void {
        expect(compiledWorker())->not->toMatch('/^\s*(import|export)\b/m')
            ->and(compiledWorker())->not->toContain('import(')
            ->and(compiledWorker())->not->toContain('import.meta');
    });

    it('is the same for any revision: the address says the version, the file does not', function (): void {
        expect($this->get(route('worker.app.sw', ['acme', 'v' => 'abc']))->getContent())->toBe($this->get(route('worker.app.sw', 'acme'))->getContent());
    });

    it('carries nothing of anyone: no cookie in, none out', function (): void {
        $this->get(route('worker.app.sw', 'acme'))->assertOk()->assertHeaderMissing('Set-Cookie');
        $this->withCookie(config()->string('session.cookie'), 'a-session-id')->get(route('worker.app.sw', 'acme'))->assertOk()->assertHeaderMissing('Set-Cookie');
        expect(DB::table('sessions')->count())->toBe(0);
    });

    it('answers the same 404 for a company that does not exist and for a blocked one', function (): void {
        Tenant::factory()->create(['slug' => 'blocked', ...suspension()]);

        $this->get(route('worker.app.sw', 'nadie'))->assertNotFound();
        $this->get(route('worker.app.sw', 'blocked'))->assertNotFound();
    });

    it('switched off, is a worker that undoes itself: it drops this company\'s caches and unregisters', function (): void {
        config(['worker_access.pwa_sw_kill' => true]);

        $response = $this->get(route('worker.app.sw', 'acme'))->assertOk();

        expect($response->headers->get('Content-Type'))->toStartWith('text/javascript')
            ->and($response->headers->get('Cache-Control'))->toContain('no-cache')
            ->and($response->headers->get('Service-Worker-Allowed'))->toBe('/me/acme')
            ->and($response->getContent())->toContain('unregister')
            ->and($response->getContent())->toContain('caches.delete')
            ->and($response->getContent())->toContain('humetria-pwa-acme-')
            ->and($response->getContent())->not->toContain("addEventListener('fetch'")
            ->and($response->getContent())->not->toContain(compiledWorker());
    });

    it('switched off, names only its own company\'s caches', function (): void {
        Tenant::factory()->create(['slug' => 'boreal']);
        config(['worker_access.pwa_sw_kill' => true]);

        $content = $this->get(route('worker.app.sw', 'boreal'))->getContent();

        expect($content)->toContain('humetria-pwa-boreal-')
            ->and($content)->not->toContain('humetria-pwa-acme-');
    });

    it('switched off, never switches off the delivery of marks: an empty batch is still a 422, not a 404 or a 503', function (): void {
        config(['worker_access.pwa_sw_kill' => true]);

        $this->postJson(route('attendance.device.punch.offline', 'acme'), ['items' => []])->assertUnprocessable();
    });
});

describe('the shell', function (): void {
    it('is a page of the company with no inline script and its files from the build', function (): void {
        $html = $this->get(route('worker.app.offline', 'acme'))->assertOk()->getContent();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);

        expect($xpath->query('//script[not(@src)]')->length)->toBe(0)
            ->and($xpath->query('//script[@src]')->length)->toBeGreaterThan(0);

        foreach ($xpath->query('//script[@src]|//link[@rel="stylesheet" or @rel="modulepreload"]') as $node) {
            expect($node->getAttribute($node->nodeName === 'script' ? 'src' : 'href'))->toContain('/build/assets/');
        }

        $app = $xpath->query('//div[@id="offline-app"]')->item(0);
        expect($app->getAttribute('data-company'))->toBe('Acme Industrial')
            ->and($app->getAttribute('data-home-url'))->toBe(route('worker.home', 'acme', absolute: false))
            ->and($xpath->query('//meta[@name="pwa-sw-kill"]')->length)->toBe(0)
            ->and($xpath->query('//link[@rel="manifest"]/@href')->item(0)?->nodeValue)->toEndWith('/me/acme/manifest.webmanifest');
    });

    it('carries the addresses of the queue when the company has the registro de jornada: Marcar, the delivery and the tickets', function (): void {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$this->get(route('worker.app.offline', 'acme'))->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $app = (new DOMXPath($dom))->query('//div[@id="offline-app"]')->item(0);

        expect($app->getAttribute('data-punch-url'))->toBe(route('attendance.device.punch.show', 'acme', absolute: false))
            ->and($app->getAttribute('data-deliver-url'))->toBe(route('attendance.device.punch.offline', 'acme', absolute: false))
            ->and($app->getAttribute('data-tickets-url'))->toBe(route('attendance.device.tickets', 'acme', absolute: false));
    });

    it('leaves those addresses empty without the registro de jornada, so the app only shows the start', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$this->get(route('worker.app.offline', 'acme'))->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $app = (new DOMXPath($dom))->query('//div[@id="offline-app"]')->item(0);

        expect($app->getAttribute('data-punch-url'))->toBe('')
            ->and($app->getAttribute('data-deliver-url'))->toBe('')
            ->and($app->getAttribute('data-tickets-url'))->toBe('')
            ->and($app->getAttribute('data-home-url'))->toBe(route('worker.home', 'acme', absolute: false));
    });

    it('wears the accent of the company, after the stylesheet so it wins, and keeps the status bar the color of the page', function (): void {
        $this->tenant->update(['brand_color' => '#e91e63']);
        $html = (string) $this->get(route('worker.app.offline', 'acme'))->assertOk()->getContent();

        expect(preg_match('/<style id="brand-accent" nonce="[^"]+">:root\{--primary:[^<]*\.dark\{[^<]*<\/style>/', $html))->toBe(1)
            ->and(strpos($html, 'id="brand-accent"'))->toBeGreaterThan(strpos($html, '/build/assets/app'))
            ->and($html)->toContain('<meta name="theme-color" content="#fbfdfc" media="(prefers-color-scheme: light)">')
            ->toContain('<meta name="theme-color" content="#0f1716" media="(prefers-color-scheme: dark)">');
    });

    it('keeps the accent of Humetría for a company with none of its own', function (): void {
        expect((string) $this->get(route('worker.app.offline', 'acme'))->getContent())->not->toContain('id="brand-accent"');
    });

    it('says the worker is switched off only when it is', function (): void {
        config(['worker_access.pwa_sw_kill' => true]);

        expect($this->get(route('worker.app.offline', 'acme'))->getContent())->toContain('<meta name="pwa-sw-kill" content="1">');
    });

    it('carries nothing of anyone: no name, no token, no cookie, the same with a session', function (): void {
        $visitor = $this->get(route('worker.app.offline', 'acme'))->assertOk()->assertHeaderMissing('Set-Cookie');
        $withSession = $this->withCookie(config()->string('session.cookie'), 'a-session-id')->get(route('worker.app.offline', 'acme'))
            ->assertOk()->assertHeaderMissing('Set-Cookie');

        // Each answer has its own CSP nonce, and a long-lived app (the test) preloads the fonts only the first time: nothing else differs.
        $same = fn (string $html): string => preg_replace(['/nonce="[^"]+"/', '/<link rel="preload"[^>]*>\s*/'], '', $html) ?? '';

        expect($same((string) $withSession->getContent()))->toBe($same((string) $visitor->getContent()))
            ->and($visitor->getContent())->not->toContain('csrf-token')
            ->and($visitor->getContent())->not->toContain('_token')
            ->and(DB::table('sessions')->count())->toBe(0);
    });

    it('answers the same 404 for a company that does not exist and for a blocked one', function (): void {
        Tenant::factory()->create(['slug' => 'blocked', ...suspension()]);

        $this->get(route('worker.app.offline', 'nadie'))->assertNotFound();
        $this->get(route('worker.app.offline', 'blocked'))->assertNotFound();
    });
});

describe('the company\'s own icon and short name', function (): void {
    beforeEach(function (): void {
        $this->tenant->forceFill(['app_icon_path' => "icons/{$this->tenant->id}/a1b2", 'app_short_name' => 'Acme'])->save();
    });

    it('lists the icons of the company in the manifest, any and maskable apart, and its short name', function (): void {
        $url = fn (string $file): string => Illuminate\Support\Facades\Storage::disk('public')->url("icons/{$this->tenant->id}/a1b2/{$file}");
        $response = $this->get(route('worker.app.manifest', 'acme'))->assertOk();

        expect($response->json('icons'))->toBe([
            ['src' => $url('apple-180.png'), 'sizes' => '180x180', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => $url('any-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => $url('any-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => $url('maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ])->and($response->json('short_name'))->toBe('Acme');
    });

    it('never changes what makes it the same app: its id, scope and start', function (): void {
        $response = $this->get(route('worker.app.manifest', 'acme'))->assertOk();

        expect($response->json('id'))->toBe('/me/acme/punch')
            ->and($response->json('scope'))->toBe('/me/acme')
            ->and($response->json('start_url'))->toBe('/me/acme/punch');
    });
});
