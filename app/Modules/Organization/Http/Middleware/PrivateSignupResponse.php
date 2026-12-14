<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Of the public signup form: nothing is kept (no-store), nothing is sent along (no referrer: the token is in the address)
 * and nobody indexes it. SecurityHeaders keeps a header the response already carries, so these win over its defaults.
 */
final class PrivateSignupResponse
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
