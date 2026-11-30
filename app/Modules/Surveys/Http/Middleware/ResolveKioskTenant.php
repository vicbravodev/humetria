<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Middleware;

use App\Modules\Tenancy\Contracts\Companies;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The company of a tablet's route (s/k/{tenant:slug}/...), which carries no account: works inside the company of the slug,
 * as ResolveTenant does for the panel. An unknown company and one that may not be used (suspended) get the same 404. Whether
 * the company may use Encuestas is the answer's to say (AnswerGate), as by the open link.
 */
final readonly class ResolveKioskTenant
{
    public function __construct(private Companies $companies) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('tenant');
        abort_if(! is_string($slug) || $this->companies->enterBySlug($slug) === null, 404);

        return $next($request);
    }
}
