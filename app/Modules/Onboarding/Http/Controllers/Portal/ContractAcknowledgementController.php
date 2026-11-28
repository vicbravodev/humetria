<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Controllers\Portal;

use App\Modules\Onboarding\Actions\AcknowledgeContract;
use App\Modules\Onboarding\Http\Requests\ContractAcknowledgementRequest;
use App\Modules\Onboarding\Support\PortalOnboarding;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use App\Modules\WorkerAccess\Contracts\WorkerSignatures;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * The acknowledgement of the contract in «Mi ingreso» (design §7): a challenge for the person's file, and its signature with
 * their key. The signature is of a key of theirs, so it proves it is them: no other recent proof is asked. A signature that
 * does not verify, for another purpose or of somebody else's key gets one refusal (422). The answer says where to go next.
 */
final readonly class ContractAcknowledgementController
{
    public function __construct(private WorkerSession $session) {}

    public function options(WorkerSignatures $signatures): JsonResponse
    {
        $person = $this->session->current() ?? abort(404);
        $file = PortalOnboarding::openFile($person->employeeId) ?? abort(404);

        return response()->json($signatures->options(self::context($file->id)))->header('Cache-Control', 'no-store, private');
    }

    public function store(ContractAcknowledgementRequest $request, string $tenant, WorkerSignatures $signatures, AcknowledgeContract $acknowledge): JsonResponse
    {
        $file = $request->onboardingFile();
        $signed = $signatures->verify(self::context($file->id), $request->credential());

        if ($signed?->employeeId !== $request->employeeId()) {
            // Ids only: never the credential nor the body.
            Log::warning('onboarding.contract_acknowledgement_refused', ['file_id' => $file->id]);

            return response()->json(['message' => 'No pudimos comprobar su llave. Intente de nuevo.'], 422)->header('Cache-Control', 'no-store, private');
        }

        $outcome = $acknowledge->handle($file, $signed->credentialId, $request->read());
        abort_if($outcome === 'incomplete', 404);
        Inertia::flash('toast', $outcome === 'acknowledged'
            ? ['type' => 'success', 'message' => 'Firmó el acuse de su contrato.']
            : ['type' => 'error', 'message' => 'Su contrato cambió. Léalo de nuevo antes de firmar el acuse.']);
        $next = PortalOnboarding::openFile($request->employeeId()) === null ? route('worker.home', $tenant) : route('portal.onboarding.show', $tenant);

        return response()->json(['redirect' => $next])->header('Cache-Control', 'no-store, private');
    }

    /** The challenges of a contract are its own: not those to prove, to enter nor to mark. */
    private static function context(string $fileId): string
    {
        return "contract:{$fileId}";
    }
}
