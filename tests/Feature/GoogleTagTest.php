<?php

declare(strict_types=1);

use App\Http\GoogleTag;
use App\Models\User;
use Illuminate\Testing\TestResponse;

mutates(GoogleTag::class);

const GOOGLE_TAG = 'GTM-KCRK5MQD';

function taggingWith(string $id = GOOGLE_TAG, string $consent = 'granted'): void
{
    config(['services.google_ads.tag_id' => $id, 'services.posthog.consent_default' => $consent]);
}

function googleTagIn(TestResponse $response): bool
{
    return str_contains((string) $response->getContent(), 'googletagmanager.com/gtm.js');
}

it('loads the Google tag once on a measured page, for a visitor without a session, with consent and a container id', function (string $route): void {
    taggingWith();

    $response = $this->get(route($route))->assertOk();
    $html = (string) $response->getContent();

    expect(substr_count($html, 'https://www.googletagmanager.com/gtm.js?id='.GOOGLE_TAG))->toBe(1)
        ->and($html)->toContain('function gtag(){dataLayer.push(arguments);}')
        ->and($html)->toContain("gtag('js', new Date());");
})->with(['home', 'tools.attendance', 'guides.workday-2027']);

it('signs both scripts of the Google tag with the nonce of the policy', function (): void {
    taggingWith();

    $response = $this->get(route('home'));
    preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $match);

    preg_match_all('/<script(?=[^>]*googletagmanager)[^>]*>|<script[^>]*>(?=\s*window\.dataLayer)/', (string) $response->getContent(), $scripts);

    expect($scripts[0])->toHaveCount(2)->each->toContain('nonce="'.$match[1].'"');
});

it('loads no Google tag without consent, without a container id, with a malformed one, with a session or outside the measured pages', function (Closure $visit, string $id, string $consent): void {
    taggingWith($id, $consent);

    $response = $visit();

    expect(googleTagIn($response))->toBeFalse()
        ->and((string) $response->headers->get('Content-Security-Policy'))->not->toContain('google');
})->with([
    'consent denied' => [fn (): TestResponse => test()->get(route('home')), GOOGLE_TAG, 'denied'],
    'no container' => [fn (): TestResponse => test()->get(route('home')), '', 'granted'],
    'a malformed container' => [fn (): TestResponse => test()->get(route('home')), 'GTM-"><script>', 'granted'],
    'a session' => [fn (): TestResponse => test()->actingAs(User::factory()->create())->get(route('home')), GOOGLE_TAG, 'granted'],
    'the privacy notice' => [fn (): TestResponse => test()->get(route('privacy-notice')), GOOGLE_TAG, 'granted'],
    'the login' => [fn (): TestResponse => test()->get(route('login')), GOOGLE_TAG, 'granted'],
]);

it('loads the Google tag without PostHog: it depends on consent, not on the PostHog token', function (): void {
    taggingWith();
    config(['services.posthog.project_token' => '']);

    expect(googleTagIn($this->get(route('home'))))->toBeTrue();
});

it('opens Google only where the tag loads: its script, its conversion pixels, requests and frame', function (): void {
    taggingWith();

    $policy = (string) $this->get(route('home'))->headers->get('Content-Security-Policy');

    expect($policy)->toContain("script-src 'self' 'nonce-")
        ->and($policy)->toMatch('/script-src [^;]*https:\/\/www\.googletagmanager\.com/')
        ->and($policy)->toMatch('/script-src [^;]*https:\/\/www\.googleadservices\.com/')
        ->and($policy)->toMatch('/img-src [^;]*https:\/\/www\.google\.com\.mx/')
        ->and($policy)->toMatch('/img-src [^;]*https:\/\/googleads\.g\.doubleclick\.net/')
        ->and($policy)->toMatch('/connect-src [^;]*https:\/\/www\.google\.com/')
        ->and($policy)->toMatch('/frame-src https:\/\/td\.doubleclick\.net/')
        ->and($policy)->not->toContain('unsafe-inline')->not->toContain('unsafe-eval')->not->toContain('strict-dynamic');
});

it('opens exactly the Google origins the tag uses, in each directive, and nothing else changes', function (): void {
    taggingWith();

    $response = $this->get(route('home'));
    preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $match);
    $nonce = $match[1];
    $sonner = "'sha256-47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=' 'sha256-StEaX+se6YS7pqjzrzMIA0KaX9zF/8zAhvQXZAe5epY='";
    $films = (string) parse_url(config()->string('app.films_url'), PHP_URL_HOST);
    $films = $films === '' || $films === 'localhost' ? '' : ' https://'.$films;

    $response->assertHeader('Content-Security-Policy', implode('; ', [
        "default-src 'self'",
        "script-src 'self' 'nonce-{$nonce}' https://www.googletagmanager.com https://www.googleadservices.com https://googleads.g.doubleclick.net https://www.google.com",
        "style-src 'self' 'nonce-{$nonce}' {$sonner}",
        "img-src 'self' data:{$films} https://www.googletagmanager.com https://www.googleadservices.com https://googleads.g.doubleclick.net https://ad.doubleclick.net https://www.google.com https://www.google.com.mx",
        "media-src 'self'{$films}",
        "font-src 'self'",
        "connect-src 'self' https://www.googletagmanager.com https://www.googleadservices.com https://googleads.g.doubleclick.net https://ad.doubleclick.net https://pagead2.googlesyndication.com https://www.google.com https://www.google.com.mx https://google.com",
        'frame-src https://td.doubleclick.net https://www.googletagmanager.com',
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'none'",
    ]));
});
