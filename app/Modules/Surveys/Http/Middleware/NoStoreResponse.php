<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Of the pages a person answers a survey on: nothing is kept (no-store, so the next person on a shared phone cannot go back
 * to them), nothing is sent along (no referrer: the address carries the link) and nobody indexes them. SecurityHeaders keeps a
 * header the response already carries, so these win over its defaults.
 */
final class NoStoreResponse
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
