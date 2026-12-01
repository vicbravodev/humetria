<?php

declare(strict_types=1);

namespace App\Modules\Operations\Http\Middleware;

use App\Modules\Operations\Support\HealthReport;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Outside the throttle, which counts in the cache (Postgres in production): with the database down it fails before the controller,
 * and the monitor must still read the states, never a 500.
 */
final readonly class AnswerWhenUnreachable
{
    public function __construct(private HealthReport $report) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        return $response->getStatusCode() === 500 ? $this->report->respond(failing: true) : $response;
    }
}
