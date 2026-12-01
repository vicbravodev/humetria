<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Behind Cloudflare, the address the app sees is the edge's, shared by everyone who comes through it: every throttle "per
 * address" would be one bucket for a whole plant. When that address is one of Cloudflare's (config trustedproxy.cloudflare),
 * the person's own one is CF-Connecting-IP, and it becomes the request's address. From anyone else the header is ignored, so
 * nobody who reaches the origin directly can choose their address. Runs after TrustProxies, which already resolved the edge.
 */
final class TrustCloudflare
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $person = $request->headers->get('CF-Connecting-IP');
        $edge = $request->ip();

        if (is_string($person) && filter_var($person, FILTER_VALIDATE_IP) !== false && $edge !== null && IpUtils::checkIp($edge, config()->array('trustedproxy.cloudflare'))) {
            // Through the trusted proxy the address comes from X-Forwarded-For; with none, from the connection itself. Either
            // way only the address changes: the scheme and host the proxy reported stay believed.
            $request->isFromTrustedProxy()
                ? $request->headers->set('X-Forwarded-For', $person)
                : $request->server->set('REMOTE_ADDR', $person);
        }

        return $next($request);
    }
}
