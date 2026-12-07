<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Http\Middleware\AttachOfflineTickets;
use App\Modules\Attendance\Http\Requests\AcceptAgreementRequest;
use App\Modules\Attendance\Support\AgreementSignableSource;
use App\Modules\Attendance\Support\AgreementStatus;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Attendance\Support\PendingSignatures;
use App\Modules\Attendance\Support\PunchMemory;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;

/**
 * A person signs the agreement on the electronic record from Marcar (or their portal), a step of its own before their first
 * mark and again when its text changes (criterio 5.1; spec «Firma por documento» §7): they read it, draw their signature and
 * confirm with their key, leaving an acta. With no account: the person is the one Marcar remembers in this browser (a mark
 * refused for the agreement, in the last minutes) or whose portal is open in it; nobody else's agreement is begun. Only a
 * signature begun in this session completes, and only with that person's key: any other, a revoked key or a person who left
 * gets the same 404. A version that is not the current one gets a 409 with the current text, to read first.
 */
final readonly class AgreementController
{
    /** The signatures of the agreement begun in this session and not completed (PendingSignatures). */
    private const string PENDING = 'attendance.agreement.pending';

    public function __construct(private CurrentTenant $tenant, private WorkerSession $portal, private AgreementStatus $status, private CurrentAgreement $agreement) {}

    public function options(AcceptAgreementRequest $request, AgreementSignableSource $source, DocumentSignatures $signatures): JsonResponse
    {
        $employeeId = PunchMemory::employeeId($request->session()) ?? $this->portal->current()->employeeId ?? abort(404);

        if ($request->version() !== $this->agreement->get()->version) {
            return $this->outdated();
        }

        if ($this->status->accepted($employeeId)) {
            return self::json(['accepted' => true]);
        }

        $document = $source->find(AgreementSignableSource::KIND, (string) $request->version(), Signer::person($employeeId)) ?? abort(404);
        $pending = $signatures->beginWithWorkerKey($document, $employeeId, $request->stroke());
        PendingSignatures::keep($request->session(), self::PENDING, $pending->id, $employeeId);

        return self::json(['pending' => $pending->id, 'options' => $pending->options]);
    }

    public function accept(AcceptAgreementRequest $request, AgreementSignableSource $source, DocumentSignatures $signatures): JsonResponse
    {
        $employeeId = PendingSignatures::claim($request->session(), self::PENDING, $request->pendingId()) ?? abort(404);
        $signer = Signer::person($employeeId);
        $result = $signatures->complete($request->pendingId(), $request->credential(), fn (string $id, SignableDocument $frozen): bool => $source->signed($frozen, $signer, $id));

        if ($result->status === 'unverified') {
            // Ids only: never the credential, the address or the body.
            Log::warning('attendance.agreement_unverified', ['tenant_id' => $this->tenant->id(), 'request_id' => Context::get('request_id')]);
            abort(404);
        }

        // The key proved the person: their tickets come with the answer.
        AttachOfflineTickets::signedBy($employeeId);

        return $result->status === 'signed' || $this->status->accepted($employeeId) ? self::json(['accepted' => true]) : $this->outdated();
    }

    private function outdated(): JsonResponse
    {
        $current = $this->agreement->get();

        return self::json(['reason' => 'agreement_outdated', 'agreement' => ['version' => $current->version, 'body' => AgreementSignableSource::text($current->body)]], 409);
    }

    /** @param  array<string, mixed>  $body */
    private static function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
