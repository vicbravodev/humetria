<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers the load of the menu's count of Pendientes, which comes after each page (ResolveTenant shares it deferred), without
 * opening the page again: its own queries and what it records when seen (an audit entry, a log) happen once. It is the last
 * middleware of the company's group, so the count reaches only whoever got past that group's gates: membership
 * (ResolveTenant), the company's single sign-on (RequireSsoWhenEnforced), a suspended company, a union, the modules and the
 * route's permission. Gates declared on a nested group or on a route (BlockWhileImpersonating in routes/compensation.php,
 * AllowAssistant in routes/assistant.php) run after it and do not hold the count back; it is the person's own count of the
 * company, not the page's data.
 */
final class AnswerPendingCount
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $component = $request->header(Header::PARTIAL_COMPONENT);

        if ($request->isMethod('GET') && $request->inertia() && $request->header(Header::PARTIAL_ONLY) === ResolveTenant::PENDING && is_string($component)) {
            return Inertia::render($component)->toResponse($request);
        }

        return $next($request);
    }
}
