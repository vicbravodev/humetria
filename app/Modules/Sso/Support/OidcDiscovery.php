<?php

declare(strict_types=1);

namespace App\Modules\Sso\Support;

use App\Modules\Sso\Contracts\HostAddresses;
use App\Modules\Sso\Exceptions\SsoSignInFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Reads the discovery document of the issuer a company configured. The issuer it names must be the one asked for, and every
 * endpoint must be https: a document that says otherwise is not trusted. The issuer and the token endpoint, which the server
 * itself calls, must point only to public addresses: a name that resolves inside the network (or to nothing) is never asked,
 * and the discovery is not followed through a redirect.
 */
final readonly class OidcDiscovery
{
    public function __construct(private HostAddresses $addresses) {}

    /**
     * @throws SsoSignInFailed
     */
    public function endpoints(string $issuer): OidcEndpoints
    {
        $this->ensurePublic($issuer);

        try {
            $response = Http::timeout(5)->withoutRedirecting()->acceptJson()->get($issuer.'/.well-known/openid-configuration');
        } catch (ConnectionException) {
            throw new SsoSignInFailed('discovery_unreachable');
        }

        // A redirect is not followed, so it counts as no answer, like an error.
        if (! $response->successful()) {
            throw new SsoSignInFailed('discovery_unreachable');
        }

        $document = $response->json();

        $named = is_array($document) ? $document : [];

        if (! is_string($named['issuer'] ?? null) || rtrim($named['issuer'], '/') !== $issuer) {
            throw new SsoSignInFailed('discovery_issuer_mismatch');
        }

        $authorization = $named['authorization_endpoint'] ?? null;
        $token = $named['token_endpoint'] ?? null;

        if (! is_string($authorization) || ! is_string($token) || ! Str::startsWith($authorization, 'https://') || ! Str::startsWith($token, 'https://')) {
            throw new SsoSignInFailed('discovery_endpoints_invalid');
        }

        $this->ensurePublic($token);

        return new OidcEndpoints($issuer, $authorization, $token);
    }

    /**
     * @throws SsoSignInFailed
     */
    private function ensurePublic(string $url): void
    {
        // Known limit: checked before the call, not pinned to it; a name that changes its answer in between (DNS rebinding) is
        // not stopped. The owner who sets the issuer is already trusted with the company, and nothing of the answer is shown.
        $host = parse_url($url, PHP_URL_HOST);
        $addresses = is_string($host) ? $this->addresses->of($host) : [];
        $public = array_filter($addresses, fn (string $address): bool => filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false);

        if ($addresses === [] || count($public) !== count($addresses)) {
            throw new SsoSignInFailed('provider_not_public');
        }
    }
}
