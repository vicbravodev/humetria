<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\PendingSignature;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\SignatureResult;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Exceptions\DocumentWithdrawn;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\WorkerAccess\Contracts\WorkerSignatures;
use App\Modules\WorkerAccess\Data\BoundSignature;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * A person signs a document with their key: the acta's id is drawn when the signature begins, so the manifest (with it as
 * nonce) is fixed and its hash is the challenge the key signs. On completing, the key must be the person's, and the module,
 * asked again with the same signer and answer, must give the same text and file; the acta and the module's acknowledgement
 * are written together or not at all.
 */
final readonly class Signing implements DocumentSignatures
{
    public function __construct(
        private CurrentTenant $tenant,
        private Roster $roster,
        private WorkerSignatures $keys,
        private PendingStore $pending,
    ) {}

    public function beginWithWorkerKey(SignableDocument $document, string $employeeId, ?Stroke $stroke): PendingSignature
    {
        if ($stroke !== null && ! $document->withStroke) {
            throw new InvalidArgumentException('This document is signed without a stroke.');
        }

        $name = $this->roster->find($employeeId)->name ?? throw new InvalidArgumentException('Only a person of the company signs.');
        $pending = new PendingSigning($document, $employeeId, $name, $stroke, Str::uuid()->toString());
        $id = $this->pending->put($pending);

        return new PendingSignature($id, $this->keys->boundOptions(self::context($id), $this->challenge($pending)));
    }

    public function complete(string $pendingId, array $response, Closure $apply): SignatureResult
    {
        $pending = $this->pending->take($pendingId);
        $signed = $pending === null ? null : $this->keys->verifyBound(self::context($pendingId), $this->challenge($pending), $response);

        if ($pending === null || $signed === null || $signed->employeeId !== $pending->employeeId) {
            return new SignatureResult('unverified', null);
        }

        if (! $this->unchanged($pending)) {
            return new SignatureResult('changed', null);
        }

        try {
            $signature = DB::transaction(function () use ($pending, $signed, $response, $apply): Signature {
                $signature = $this->record($pending, $signed, $response);

                return $apply($signature->id, $pending->document) ? $signature : throw new DocumentWithdrawn;
            });
        } catch (DocumentWithdrawn) {
            return new SignatureResult('changed', null);
        }

        Log::info('signatures.recorded', ['signature_id' => $signature->id, 'kind' => $signature->kind, 'method' => $signature->method->value]);

        return new SignatureResult('signed', $signature->id);
    }

    /**
     * The module, asked again now, gives the same text and file.
     *
     * @throws LogicException when two modules hand out the document's kind
     */
    private function unchanged(PendingSigning $pending): bool
    {
        $document = $pending->document;
        $sources = array_filter(iterator_to_array(app()->tagged(SignableSource::TAG), false), fn (mixed $source): bool => $source instanceof SignableSource && in_array($document->kind, $source->kinds(), true));

        if (count($sources) > 1) {
            throw new LogicException("Two modules hand out the kind {$document->kind}.");
        }

        $source = reset($sources);
        $now = $source instanceof SignableSource ? $source->find($document->kind, $document->reference, Signer::person($pending->employeeId), $document->answer) : null;

        return $now !== null
            && Manifest::textSha256($now->text) === Manifest::textSha256($document->text)
            && $now->fileSha256 === $document->fileSha256;
    }

    /**
     * @param  array<mixed>  $response
     */
    private function record(PendingSigning $pending, BoundSignature $signed, array $response): Signature
    {
        $document = $pending->document;
        $signature = new Signature([
            'tenant_id' => $this->tenant->id(),
            'signer_employee_id' => $pending->employeeId,
            'signer_name' => $pending->signerName,
            'kind' => $document->kind,
            'reference' => $document->reference,
            'title' => $document->title,
            'text' => $document->text,
            'text_sha256' => Manifest::textSha256($document->text),
            'file_sha256' => $document->fileSha256,
            'stroke' => $pending->stroke?->toArray(),
            'stroke_sha256' => $pending->stroke?->sha256(),
            'manifest_sha256' => bin2hex($this->challenge($pending)),
            'method' => SignatureMethod::WorkerKey,
            'key_credential_id' => $signed->credentialId,
            'key_public_key' => $signed->publicKey,
            'key_user_handle' => $signed->userHandle,
            'assertion' => $response,
            'key_rp_id' => config()->string('fortify.passkeys.relying_party_id'),
            'key_origin' => self::origin($response),
            // 24 random characters of [a-z0-9]: the code the acta's QR carries.
            'verification_code' => Str::lower(Str::random(24)),
            'signed_at' => now(),
        ]);
        // Drawn when the signature began: it is the manifest's nonce.
        $signature->id = $pending->signatureId;
        $signature->save();

        return $signature;
    }

    /**
     * The origin the key's answer was given at (its client data), already checked by `verifyBound`.
     *
     * @param  array<mixed>  $response
     */
    private static function origin(array $response): string
    {
        $answer = $response['response'] ?? null;
        $encoded = is_array($answer) ? $answer['clientDataJSON'] ?? null : null;
        $clientData = is_string($encoded) ? json_decode(base64_decode(strtr($encoded, '-_', '+/'), true) ?: '', true) : null;

        return is_array($clientData) && is_string($clientData['origin'] ?? null) ? $clientData['origin'] : throw new InvalidArgumentException('A verified answer names its origin.');
    }

    private function challenge(PendingSigning $pending): string
    {
        return Manifest::hash($this->tenant->id(), Signer::person($pending->employeeId), $pending->signerName, $pending->document, $pending->stroke, $pending->signatureId);
    }

    private static function context(string $pendingId): string
    {
        return 'signatures:'.$pendingId;
    }
}
