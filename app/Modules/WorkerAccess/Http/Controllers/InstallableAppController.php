<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CompanyBranding;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;

/**
 * The installable app of a company's people: what the browser reads to put their pages on the phone's home screen. No
 * account, no session and no cookie (the routes carry none): only what the company's own entry already shows.
 */
final readonly class InstallableAppController
{
    /** The page's own background (app.blade.php), so the phone paints no flash of another color while the app opens. */
    private const string BACKGROUND = '#FBFDFC';

    public function __construct(private Companies $companies, private CompanyBranding $branding) {}

    /**
     * The manifest of the company of the slug. The app is one per company, inside `/me/{slug}`; the icon opens Marcar when
     * the company has the registro de jornada (without the module, Marcar answers 404) and the person's start otherwise.
     * With it, a long press of the icon offers Marcar, Mi semana and Mi portal; without it there is only the start to open.
     */
    public function manifest(string $tenant): JsonResponse
    {
        $company = $this->companies->current();
        $home = route('worker.home', $tenant, absolute: false);
        $punch = route('attendance.device.punch.show', $tenant, absolute: false);
        $marks = $company->allows('attendance');
        $icon = $company->appIcon;
        $shortcuts = $marks ? ['shortcuts' => [
            ['name' => 'Marcar', 'url' => $punch],
            ['name' => 'Mi semana', 'url' => route('attendance.device.week.show', $tenant, absolute: false)],
            ['name' => 'Mi portal', 'url' => $home],
        ]] : [];

        return response()->json([
            'id' => $punch,
            'scope' => $home,
            'start_url' => $marks ? $punch : $home,
            'name' => $company->tradeName,
            'short_name' => $company->shortName(),
            'lang' => 'es-MX',
            'dir' => 'ltr',
            'display' => 'standalone',
            'background_color' => self::BACKGROUND,
            'theme_color' => self::BACKGROUND,
            // The company's icon when it gave one (Configuración › Marca), Humetría's otherwise. The first `any` of 192 is the one
            // the service worker puts on a notice (sw-rules, iconOf).
            'icons' => [
                ['src' => $icon->apple180 ?? '/apple-touch-icon-180.png', 'sizes' => '180x180', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $icon->any192 ?? '/app-icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $icon->any512 ?? '/app-icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $icon->maskable512 ?? '/app-icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            ...$shortcuts,
        ], headers: ['Content-Type' => 'application/manifest+json']);
    }

    /**
     * The service worker of the company's app: the file `npm run build:sw` compiled, as it is (one classic file with no
     * import: served from `/me/{slug}/sw.js`, an import would resolve against that address and the worker would never
     * activate). The version comes in the address (`?v=`, the page's revision) and is ignored here: it only makes the
     * browser see a new script. The scope is wider than the file's own folder, hence `Service-Worker-Allowed`. With
     * `PWA_SW_KILL` the answer is a worker that undoes itself instead; it never touches the delivery of marks.
     */
    public function serviceWorker(string $tenant): Response
    {
        $worker = config()->boolean('worker_access.pwa_sw_kill') ? $this->shutdown($tenant) : File::get(public_path('build/pwa/sw.js'));

        return response($worker, headers: [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => route('worker.home', $tenant, absolute: false),
        ]);
    }

    /**
     * The shell the worker keeps (`/me/{slug}/offline`) and the phone opens when there is no network: a static page that
     * names the company and the way back to the person's start, and (with the registro de jornada) where Marcar, the delivery
     * of the queue and the tickets are, so the app can mark without a connection. Never a person, a session, a CSRF token nor the time.
     */
    public function offline(string $tenant): View
    {
        $company = $this->companies->current();
        // Marcar, the delivery of the queue and the tickets exist only for a company with the registro de jornada: without it
        // they are empty and the app shows only the person's start.
        $marks = $company->allows('attendance');

        return view('worker-access.offline', [
            'company' => $company->tradeName,
            'shortName' => $company->shortName(),
            'appIcon' => $company->appIcon,
            'homeUrl' => route('worker.home', $tenant, absolute: false),
            'punchUrl' => $marks ? route('attendance.device.punch.show', $tenant, absolute: false) : '',
            'deliverUrl' => $marks ? route('attendance.device.punch.offline', $tenant, absolute: false) : '',
            'ticketsUrl' => $marks ? route('attendance.device.tickets', $tenant, absolute: false) : '',
            'swKill' => config()->boolean('worker_access.pwa_sw_kill'),
            // The company's accent (always readable): the shell is kept at install, so a new accent reaches it with the next revision.
            'brandCss' => $this->branding->current()?->css,
        ]);
    }

    /**
     * A worker that takes the company's caches out, unregisters itself and reloads the open pages, with no `fetch` handler:
     * generated here (not compiled) so the slug it names is the company's. Only this company's caches (`acme` leaves
     * those of `acme-industrial` alone: what follows the prefix is a revision, which has no hyphen).
     */
    private function shutdown(string $tenant): string
    {
        $prefix = json_encode("humetria-pwa-{$tenant}-", JSON_THROW_ON_ERROR);

        return <<<JS
            self.addEventListener('install', () => { self.skipWaiting(); });
            self.addEventListener('activate', (event) => {
                event.waitUntil((async () => {
                    const prefix = {$prefix};
                    for (const key of await caches.keys()) {
                        if (key.startsWith(prefix) && !key.slice(prefix.length).includes('-')) {
                            await caches.delete(key);
                        }
                    }
                    await self.registration.unregister();
                    for (const client of await self.clients.matchAll({ type: 'window' })) {
                        client.navigate(client.url);
                    }
                })());
            });

            JS;
    }
}
