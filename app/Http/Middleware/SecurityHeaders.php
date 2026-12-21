<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Analytics;
use App\Http\GoogleTag;
use App\Http\IndexablePages;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as IlluminateResponse;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a nonce-based Content-Security-Policy, the standard security headers and `X-Robots-Tag: noindex, nofollow`
 * (except on an indexable page, see IndexablePages) on every response.
 * Registered first in the global stack so it also covers 404s of unknown URLs, binding 404s, CSRF 419s
 * and Inertia 409s. A header the response already carries is kept: a route may override one on purpose.
 */
final class SecurityHeaders
{
    /**
     * Sonner injects its stylesheet at import time with no nonce hook: an empty <style> first, then its CSS.
     * These hashes allow exactly those two contents and are tied to the sonner version pinned in package.json.
     * Upgrading sonner changes the second one: the browser tests then report the blocked style.
     */
    private const string SONNER_STYLES = "'sha256-47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=' 'sha256-StEaX+se6YS7pqjzrzMIA0KaX9zF/8zAhvQXZAe5epY='";

    /**
     * The map of a zone (Asistencia, zone-picker-map.tsx) paints OpenStreetMap's raster tiles: images only, from this
     * one origin, and only in the signed-in panel (`/admin`): the public pages and the phone's screens keep no outside
     * origin. The whole panel gets it because Inertia moves between its pages without reloading, so the policy is the
     * one of the page the person came in by. Address search goes through our own server (PlaceController), so
     * connect-src stays 'self'.
     */
    private const string MAP_TILES = 'https://tile.openstreetmap.org';

    private const string HORIZON_FONTS = 'https://fonts.bunny.net';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $devServer = $this->devServer();

        $response = $next($request);
        $framed = $this->framedByTheApp($request, $response);

        $headers = [
            'Content-Security-Policy' => $this->policy($nonce, $devServer, $this->paintsMaps($request), $this->isHorizon($request), Analytics::connectOrigins($request), GoogleTag::origins($request), $framed),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => $framed ? 'SAMEORIGIN' : 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => $this->permissions($request),
        ];

        if ($this->isDebugExceptionPage($response)) {
            unset($headers['Content-Security-Policy']);
        }

        if (App::environment('production', 'staging')) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        if (! $this->isIndexable($request, $response)) {
            $headers['X-Robots-Tag'] = 'noindex, nofollow';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        // What the app's API answers (also its refusals) carries sessions and links: nobody keeps it.
        if ($request->is('api/worker/*')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    /**
     * Closed for the whole app, except the documents the person who works opens under `/me/{slug}`: their own origin may
     * use the camera (Marcar reads the QR of the center's screen) and the position (Marcar checks the zone). The policy only
     * allows: the browser still asks the person, and a page that never calls either asks nothing. Setting it on every GET
     * document under `/me` (not on Marcar alone) is what lets Inertia move from the start to Marcar without a full load. The
     * screen of a center (`/a/{slug}/kiosk`) may use both too: the camera reads a badge, and a mark there carries where the
     * tablet is (criterio 3.4, Victor, 2026-12-10).
     */
    private function permissions(Request $request): string
    {
        $open = $request->isMethod('GET') && ($request->is('me/*') || $request->is('a/*/kiosk'));

        return 'camera='.($open ? '(self)' : '()').', microphone=(), geolocation='.($open ? '(self)' : '()').', payment=(), usb=()';
    }

    /**
     * `noindex` is the default: a page is indexable only when its route is in IndexablePages, it answered 200 and the
     * app runs in production (staging and local never get indexed), and never inside the demo company: its careers pages
     * show fictitious jobs.
     */
    private function isIndexable(Request $request, Response $response): bool
    {
        return App::isProduction()
            && $response->getStatusCode() === 200
            && IndexablePages::includes($request->route()?->getName())
            && ! resolve(DemoCompanies::class)->isCurrent();
    }

    /**
     * Laravel's debug exception page inlines its own styles and scripts without a nonce. It only renders
     * with app.debug on, which is never the case in production, so it goes without a policy.
     */
    private function isDebugExceptionPage(Response $response): bool
    {
        return Config::boolean('app.debug')
            && $response->isServerError()
            && $response instanceof IlluminateResponse
            && $response->exception !== null;
    }

    /**
     * RH reviews a PDF of Ingreso without leaving the file of the person: that one response, and only when it is the PDF,
     * lets this same origin show it in a frame. Everything else refuses every frame.
     */
    private function framedByTheApp(Request $request, Response $response): bool
    {
        return $request->routeIs('tenant.onboarding.documents.file') && $response->headers->get('Content-Type') === 'application/pdf';
    }

    private function paintsMaps(Request $request): bool
    {
        return $request->user() !== null && $request->is('admin', 'admin/*');
    }

    /**
     * Horizon compiles its Vue templates with `new Function` and ships no build without eval, and its stylesheet
     * imports a font from Bunny. The exception lives only on its path, and only for the superadmin: anyone else gets the strict policy.
     */
    private function isHorizon(Request $request): bool
    {
        $path = Config::string('horizon.path');

        return $request->is($path, $path.'/*') && Gate::allows('viewHorizon');
    }

    /**
     * PostHog's origins come from Analytics::connectOrigins: where the events go (the landing's measurement, or the error
     * reports of any other page) and, with the panel's recording on, where the project's replay settings come from. Only
     * connect-src: posthog-js ships in our own bundle, in its build that never loads external scripts.
     *
     * Google's origins come from GoogleTag::origins, only while the Google tag loads (the measured public pages, with
     * consent and without a session): the container and the conversion's scripts, pixels, requests and frame.
     *
     * @param  list<string>  $posthog
     * @param  array{script: list<string>, img: list<string>, connect: list<string>, frame: list<string>}  $google
     */
    private function policy(string $nonce, string $devServer, bool $maps, bool $horizon, array $posthog, array $google, bool $framed): string
    {
        $eval = $horizon ? " 'unsafe-eval'" : '';
        $bunny = $horizon ? ' '.self::HORIZON_FONTS : '';
        $socket = $devServer === '' ? '' : ' '.preg_replace('/^http/', 'ws', $devServer);
        $devServer = $devServer === '' ? '' : ' '.$devServer;
        $posthog = self::spaced($posthog);

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'{$eval}".self::spaced($google['script']).$devServer,
            "style-src 'self' 'nonce-{$nonce}' ".self::SONNER_STYLES.$bunny.$devServer,
            "img-src 'self' data:".$this->publicFiles().$this->films().($maps ? ' '.self::MAP_TILES : '').self::spaced($google['img']).$devServer,
            "media-src 'self'".$this->films(),
            "font-src 'self'{$bunny}{$devServer}",
            "connect-src 'self'{$devServer}{$socket}{$posthog}".self::spaced($google['connect']),
            ...($google['frame'] === [] ? [] : ['frame-src'.self::spaced($google['frame'])]),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            'frame-ancestors '.($framed ? "'self'" : "'none'"),
        ]);
    }

    /**
     * Logos and careers images live in R2's public bucket in production, served from its own domain (R2_PUBLIC_URL,
     * docs/operations/storage.md): that origin may paint images, nothing else. The private files never open an origin:
     * the app streams them. A disk on the app's own origin (the `public` disk) adds nothing.
     */
    private function publicFiles(): string
    {
        $origins = [];

        foreach (['tenant_logos', 'careers_images'] as $key) {
            $url = Config::get('filesystems.disks.'.Config::string("filesystems.{$key}").'.url');
            $origin = is_string($url) ? self::originOf($url) : null;

            if ($origin !== null && $origin !== self::originOf(Config::string('app.url'))) {
                $origins[$origin] = " {$origin}";
            }
        }

        return implode('', $origins);
    }

    /**
     * The landing's films and their posters come from R2's public domain (app.films_url): that origin may paint images and
     * play media, nothing else. Films served by the app itself add nothing.
     */
    private function films(): string
    {
        $origin = self::originOf(Config::string('app.films_url'));

        return $origin === null || $origin === self::originOf(Config::string('app.url')) ? '' : " {$origin}";
    }

    /** @param  list<string>  $origins */
    private static function spaced(array $origins): string
    {
        return implode('', array_map(fn (string $origin): string => ' '.$origin, $origins));
    }

    private static function originOf(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /**
     * The origin of the Vite dev server while it runs (the `vite` service in Sail). Only in local: a stray public/hot
     * must never widen the policy in production, and tests must not depend on a running dev server.
     */
    private function devServer(): string
    {
        if (! App::isLocal() || ! Vite::isRunningHot()) {
            return '';
        }

        return trim(File::get(Vite::hotFile()));
    }
}
