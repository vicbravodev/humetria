<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Middleware;

use App\Modules\WorkerAccess\Exceptions\WorkerApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The app says its version in every request; below the minimum the server takes (`upgrade_required`), it must update. */
final class RequireAppVersion
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $version = (string) $request->header('X-App-Version');

        if (preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1 || version_compare($version, config()->string('worker_access.app.min_version'), '<')) {
            throw new WorkerApiError('upgrade_required', 426);
        }

        return $next($request);
    }
}
