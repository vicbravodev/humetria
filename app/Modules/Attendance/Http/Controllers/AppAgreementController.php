<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Http\Requests\AppAgreementRequest;
use App\Modules\Attendance\Support\AgreementSignableSource;
use App\Modules\Attendance\Support\AgreementStatus;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * The person signs the agreement on the electronic record from the app, before their first mark and again when its text changes
 * (criterio 5.1; contract docs/api/marcar.md §3): the version they read begins it, and the phone of their session signs the
 * acta's hash, with their stroke or without one («No puedo trazar»). The person is always the session's; a pending of anybody else does not complete. A version that
 * is not the current one, or a text that changed in between, gets a 409 with the current one, to read first.
 */
final readonly class AppAgreementController
{
    public function __construct(private WorkerApp $app, private AgreementStatus $status, private CurrentAgreement $agreement, private SignatureRecords $records) {}

    public function challenge(AppAgreementRequest $request, AgreementSignableSource $source, DocumentSignatures $signatures): JsonResponse
    {
        $employeeId = $this->employeeId();

        if ($request->version() !== $this->agreement->get()->version) {
            return $this->outdated();
        }

        if ($this->status->accepted($employeeId)) {
            return self::json(['accepted' => true]);
        }

        $document = $source->find(AgreementSignableSource::KIND, (string) $request->version(), Signer::person($employeeId)) ?? abort(404);
        $pending = $signatures->beginWithAppPhone($document, $employeeId, $request->stroke());

        return self::json([
            'pending' => $pending->id,
            'challenge' => $pending->options['challenge'],
            'challengeExpiresAt' => CarbonImmutable::now()->addSeconds(config()->integer('signatures.pending_seconds'))->toIso8601ZuluString(),
        ]);
    }

    public function accept(AppAgreementRequest $request, AgreementSignableSource $source, DocumentSignatures $signatures): JsonResponse
    {
        $employeeId = $this->employeeId();
        $signer = Signer::person($employeeId);
        $result = $signatures->completeWithAppPhone($request->pendingId(), $request->signature(), fn (string $id, SignableDocument $frozen): bool => $source->signed($frozen, $signer, $id));

        if ($result->status === 'unverified') {
            // Ids only: never the signature or the body.
            Log::warning('attendance.agreement_unverified', ['employee_id' => $employeeId, 'via' => 'app']);

            return self::json(['code' => 'signature_invalid'], 422);
        }

        if ($result->status === 'signed' && $result->signatureId !== null) {
            return self::json(['accepted' => true, 'acta' => $this->acta($result->signatureId)], 201);
        }

        // Another signature accepted it first: no acta of its own.
        return $this->status->accepted($employeeId) ? self::json(['accepted' => true, 'acta' => null], 201) : $this->outdated();
    }

    /**
     * The acta just signed, with the folio printed on it (contract docs/api/firmas.md §1).
     *
     * @return array{id: string, folio: string}
     */
    private function acta(string $signatureId): array
    {
        $summary = $this->records->summaries([$signatureId])[$signatureId] ?? throw new LogicException("Acta [{$signatureId}] was just signed.");

        return ['id' => $summary->id, 'folio' => $summary->folio];
    }

    private function employeeId(): string
    {
        return $this->app->current()->employeeId ?? throw new LogicException('This route takes no session of the app.');
    }

    private function outdated(): JsonResponse
    {
        $current = $this->agreement->get();

        return self::json(['code' => 'agreement_outdated', 'agreement' => ['version' => $current->version, 'body' => AgreementSignableSource::text($current->body)]], 409);
    }

    /** @param  array<string, mixed>  $body */
    private static function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
