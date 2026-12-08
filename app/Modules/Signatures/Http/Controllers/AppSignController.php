<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Controllers;

use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Http\Requests\AppSignRequest;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Signatures\Support\SignPages;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * The person signs a document in the app (contract docs/api/jornada.md §5.3), as in their pages (PortalSignController): they
 * read it, draw their signature (or say «No puedo trazar») and the phone of the session signs the acta's hash (`sign:`). Which
 * documents the person signs is the module's to say (`SignableSource::find`); the app signs only the kinds of this version, the
 * rest stay on the web. A document not asked of the person, of another kind, or anybody else's is a 404.
 */
final readonly class AppSignController
{
    /** The kinds the app signs: the acknowledgement of the contract of «Mi ingreso». */
    private const array KINDS = ['onboarding.contract'];

    public function __construct(private WorkerApp $app) {}

    /** The document to read before signing, and the person's acta of it when they already signed. */
    public function show(AppSignRequest $request): JsonResponse
    {
        [$kind, $reference, $signer] = $this->document($request);
        $document = SignPages::find($kind, $reference, $signer);
        $acta = Signature::query()->where('kind', $kind)->where('reference', $reference)->where('signer_employee_id', $signer->employeeId)
            ->orderByDesc('signed_at')->orderByDesc('id')->first(['id', 'signed_at']);

        if ($document === null && $acta === null) {
            abort(404);
        }

        return self::json([
            'document' => $document === null ? null : SignPages::documentProps($document),
            'signed' => $acta === null ? null : ['acta' => $acta->id, 'signedAt' => $acta->signed_at->toIso8601ZuluString(), 'folio' => SignatureFolio::of($acta)],
        ]);
    }

    public function challenge(AppSignRequest $request, DocumentSignatures $signatures): JsonResponse
    {
        [$kind, $reference, $signer] = $this->document($request);
        $document = SignPages::find($kind, $reference, $signer) ?? abort(404);
        $stroke = $request->stroke();

        if ($stroke !== null && ! $document->withStroke) {
            return self::json(['code' => 'invalid_request'], 422);
        }

        $pending = $signatures->beginWithAppPhone($document, $signer->employeeId ?? throw new LogicException('A person signs here.'), $stroke);

        return self::json([
            'pending' => $pending->id,
            'challenge' => $pending->options['challenge'],
            'challengeExpiresAt' => CarbonImmutable::now()->addSeconds(config()->integer('signatures.pending_seconds'))->toIso8601ZuluString(),
        ]);
    }

    /** Completes the signature with the phone of the session: the module acknowledges the document as it was frozen. */
    public function store(AppSignRequest $request, DocumentSignatures $signatures): JsonResponse
    {
        $signer = $this->signer();
        $kind = null;
        $result = $signatures->completeWithAppPhone($request->pendingId(), $request->signature(), function (string $id, SignableDocument $frozen) use ($signer, &$kind): bool {
            $kind = $frozen->kind;

            return in_array($frozen->kind, self::KINDS, true) && SignPages::source($frozen->kind)->signed($frozen, $signer, $id);
        });

        if ($result->status === 'signed' && $result->signatureId !== null) {
            $acta = Signature::query()->findOrFail($result->signatureId);

            return self::json(['acta' => $acta->id, 'folio' => SignatureFolio::of($acta)], 201);
        }

        // Ids only: never the signature, the stroke nor the text.
        Log::warning('signatures.refused', ['kind' => $kind, 'status' => $result->status, 'via' => 'app']);

        return $result->status === 'unverified' ? self::json(['code' => 'signature_invalid'], 422) : self::json(['code' => 'document_changed'], 409);
    }

    /**
     * The document asked for, of a kind the app signs, and the person of the session who signs it.
     *
     * @return array{string, string, Signer}
     */
    private function document(AppSignRequest $request): array
    {
        abort_unless(in_array($request->kind(), self::KINDS, true), 404);

        return [$request->kind(), $request->reference(), $this->signer()];
    }

    private function signer(): Signer
    {
        return Signer::person($this->app->current()->employeeId ?? throw new LogicException('This route takes no session of the app.'));
    }

    /** @param  array<string, mixed>  $body */
    private static function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
