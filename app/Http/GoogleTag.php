<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Http\Request;

/**
 * Whether the Google tag (a Tag Manager container, for the Google Ads conversion of a demo request) loads on this
 * request, and the origins the CSP opens for it. Same rules as PostHog's measurement (Analytics): only the measured
 * public pages, only for a visitor without a session and only with consent; it does not need PostHog's token.
 */
final class GoogleTag
{
    /** Where the container and the Google Ads scripts it injects come from (a host list: the policy has no 'strict-dynamic'). */
    private const array SCRIPTS = ['https://www.googletagmanager.com', 'https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://www.google.com'];

    /** The conversion pixels: Google uses its regional domain (www.google.com.mx) besides .com. */
    private const array IMAGES = ['https://www.googletagmanager.com', 'https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://ad.doubleclick.net', 'https://www.google.com', 'https://www.google.com.mx'];

    private const array CONNECTIONS = ['https://www.googletagmanager.com', 'https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://ad.doubleclick.net', 'https://pagead2.googlesyndication.com', 'https://www.google.com', 'https://www.google.com.mx', 'https://google.com'];

    private const array FRAMES = ['https://td.doubleclick.net', 'https://www.googletagmanager.com'];

    /** The container id when the tag loads on this request; null otherwise. */
    public static function id(Request $request): ?string
    {
        $id = config('services.google_ads.tag_id');

        return is_string($id)
            && preg_match('/^GTM-[A-Z0-9]{4,12}\z/', $id) === 1
            && in_array($request->route()?->getName(), Analytics::measuredRoutes(), true)
            && $request->user() === null
            && Consent::analyticsAllowed($request) ? $id : null;
    }

    /**
     * The origins each directive adds while the tag loads; empty lists otherwise.
     *
     * @return array{script: list<string>, img: list<string>, connect: list<string>, frame: list<string>}
     */
    public static function origins(Request $request): array
    {
        return self::id($request) === null
            ? ['script' => [], 'img' => [], 'connect' => [], 'frame' => []]
            : ['script' => self::SCRIPTS, 'img' => self::IMAGES, 'connect' => self::CONNECTIONS, 'frame' => self::FRAMES];
    }
}
