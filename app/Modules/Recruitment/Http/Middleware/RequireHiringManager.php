<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Middleware;

use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * «Contratación» exists only for a person RH marked as hiring manager (design §6.4): anyone else gets a 404 that says
 * nothing more. It runs after RequireWorkerSession and before `worker.proof`, so a person without the mark is never asked
 * to prove who they are for a page that is not theirs.
 */
final readonly class RequireHiringManager
{
    public function __construct(private WorkerSession $session) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $person = $this->session->current();

        abort_if($person === null || ! HiringManager::query()->where('employee_id', $person->employeeId)->exists(), 404);

        return $next($request);
    }
}
