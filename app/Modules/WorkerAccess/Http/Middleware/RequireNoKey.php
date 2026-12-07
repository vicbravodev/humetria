<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Middleware;

use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use App\Modules\WorkerAccess\Support\RequestWorkerSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A confirmation without a signature (alias `worker.keyless:{page}`, after RequireWorkerSession) is only for a person with no
 * key in use (spec §6): whoever has one signs the document with it. They get a 409 with the address of the module's page
 * `{page}` (a route name of the person's pages, given the company's slug), where they sign; an Inertia visit goes there.
 */
final readonly class RequireNoKey
{
    public function __construct(private RequestWorkerSession $sessions, private WorkerCredentials $credentials) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $page): Response
    {
        $person = $this->sessions->current();
        abort_if($person === null, 401);

        if (($this->credentials->countsByEmployee([$person->employeeId])[$person->employeeId] ?? null)?->active > 0) {
            $url = route($page, $request->route('tenant'));

            return response()->json(['message' => 'Usted tiene su llave: firme este documento con ella.', 'url' => $url], 409, ['X-Inertia-Location' => $url]);
        }

        return $next($request);
    }
}
