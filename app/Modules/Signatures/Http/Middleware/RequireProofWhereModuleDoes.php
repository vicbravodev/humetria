<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Middleware;

use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignPages;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Router;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The person's signing page and acta (after RequireWorkerSession) take the recent proof their module's own page takes
 * (ReadBehindProof): the very `worker.proof` of the person's pages, which sends them to prove and back here. The page a
 * signature just landed on shows only its acta's folio and date, and lets the person in: signing with the key was the proof.
 */
final readonly class RequireProofWhereModuleDoes
{
    public function __construct(private WorkerSession $session, private Router $router) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $person = $this->session->current()->employeeId ?? '';
        $acta = $request->route('acta');
        [$kind, $reference] = is_string($acta)
            ? [Signature::query()->whereKey($acta)->where('signer_employee_id', $person)->value('kind'), null]
            : [$request->query('kind'), $request->query('reference')];

        if (! is_string($kind) || ! SignPages::behindProof($kind) || (is_string($reference) && SignPages::justSigned($kind, $reference, $person))) {
            return $next($request);
        }

        $response = (new Pipeline(app()))->send($request)->through($this->router->resolveMiddleware(['worker.proof']))->then($next);

        return $response instanceof Response ? $response : throw new LogicException('worker.proof answered no response.');
    }
}
