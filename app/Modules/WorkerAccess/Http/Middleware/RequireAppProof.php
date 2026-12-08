<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Middleware;

use App\Modules\WorkerAccess\Exceptions\WorkerApiError;
use App\Modules\WorkerAccess\Support\AppSession;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What is delicate in the app asks for a recent proof, after RequireAppSession. A session only opens with a signature of the
 * phone, so the proof is having opened it less than 5 minutes ago: older, the app signs again and uses the new one.
 */
final class RequireAppProof
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (AppSession::of($request)->provedAt->addMinutes(config()->integer('worker_access.proof.minutes'))->lte(CarbonImmutable::now())) {
            throw new WorkerApiError('proof_required', 403);
        }

        return $next($request);
    }
}
