<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Models\User;
use App\Modules\Organization\Contracts\Newcomers;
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
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use App\Modules\WorkerAccess\Contracts\WorkerBadges;
use App\Modules\WorkerAccess\Contracts\WorkerSignatures;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Passkeys\Passkeys;
use LogicException;
use ParagonIE\ConstantTime\Base64UrlSafe;

/**
 * A person (or an account) signs a document with their key: the acta's id is drawn when the signature begins, so the manifest
 * (with it as nonce) is fixed and its hash is the challenge the key signs. On completing, the key must be the signer's, and the
 * module, asked again with the same signer and answer, must give the same text and file; the acta and the module's
 * acknowledgement are written together or not at all. From the app, the phone's key signs the hash (`sign:` in front). On the
 * tablet the badge and its PIN stand for the key, with no challenge.
 */
final readonly class Signing implements DocumentSignatures
{
    /** What the phone of the app signs an acta's hash as: `sign:` and its 32 bytes, so a signature to mark or enter is no acta's. */
    public const string APP_PURPOSE = 'sign';

    public function __construct(
        private CurrentTenant $tenant,
        private Newcomers $people,
        private WorkerSignatures $keys,
        private AccountKeys $accountKeys,
        private WorkerBadges $badges,
        private PendingStore $pending,
        private WorkerApp $app,
    ) {}

    public function beginWithWorkerKey(SignableDocument $document, string $employeeId, ?Stroke $stroke): PendingSignature
    {
        self::ensureStroke($document, $stroke);
        $pending = new PendingSigning($document, Signer::person($employeeId), $this->personName($employeeId), $stroke, Str::uuid()->toString());
        $id = $this->pending->put($pending);

        return new PendingSignature($id, $this->keys->boundOptions(self::context($id), $this->challenge($pending)));
    }

    public function beginWithAppPhone(SignableDocument $document, string $employeeId, ?Stroke $stroke): PendingSignature
    {
        self::ensureStroke($document, $stroke);
        $pending = new PendingSigning($document, Signer::person($employeeId), $this->personName($employeeId), $stroke, Str::uuid()->toString());

        return new PendingSignature($this->pending->put($pending), ['challenge' => Base64UrlSafe::encodeUnpadded($this->challenge($pending))]);
    }

    public function completeWithAppPhone(string $pendingId, string $signature, Closure $apply): SignatureResult
    {
        $pending = $this->pending->take($pendingId);
        $proof = $pending === null ? null : $this->app->proof(self::APP_PURPOSE, $this->challenge($pending), $signature);

        // Only the phone of the person who began signs: a pending of someone else is no one's to complete.
        if ($pending === null || $proof === null || $proof->employeeId !== $pending->signer->employeeId) {
            return new SignatureResult('unverified', null);
        }

        // The copy of the key and the signature it made: the acta verifies with them alone (StoredAssertion).
        return $this->conclude($pending, SignatureMethod::AppKey, [
            'key_credential_id' => $proof->credentialId,
            'key_public_key' => $proof->publicKey,
            'key_user_handle' => $proof->employeeId,
            'assertion' => ['signature' => $signature],
        ], $apply);
    }

    public function beginWithAccountKey(SignableDocument $document, int $userId, ?Stroke $stroke): ?PendingSignature
    {
        self::ensureStroke($document, $stroke);
        $user = User::query()->find($userId);

        if ($user === null || ! $user->hasPasskeysEnabled()) {
            return null;
        }

        $pending = new PendingSigning($document, Signer::account($user->id), $user->name, $stroke, Str::uuid()->toString());

        return new PendingSignature($this->pending->put($pending), $this->accountKeys->options($user, $this->challenge($pending)));
    }

    public function signWithBadge(SignableDocument $document, string $badgeId, string $employeeId, Stroke $stroke, Closure $apply): SignatureResult
    {
        if (! $document->onTablet) {
            throw new InvalidArgumentException('This document is not signed on the tablet.');
        }

        self::ensureStroke($document, $stroke);
        $pending = new PendingSigning($document, Signer::person($employeeId), $this->personName($employeeId), $stroke, Str::uuid()->toString());

        // The badge must still be in use and be the person's own; a malformed id is no badge.
        $badge = preg_match(Signer::UUID, $badgeId) === 1 ? $this->badges->stillValid($badgeId) : null;

        if ($badge === null || $badge->employeeId !== $employeeId) {
            return new SignatureResult('unverified', null);
        }

        return $this->conclude($pending, SignatureMethod::Badge, ['badge_id' => $badgeId], $apply);
    }

    public function complete(string $pendingId, array $response, Closure $apply): SignatureResult
    {
        $pending = $this->pending->take($pendingId);
        $evidence = $pending === null ? null : $this->keyEvidence($pendingId, $pending, $response);

        if ($pending === null || $evidence === null) {
            return new SignatureResult('unverified', null);
        }

        $method = $pending->signer->userId === null ? SignatureMethod::WorkerKey : SignatureMethod::AccountKey;

        return $this->conclude($pending, $method, $evidence, $apply);
    }

    /**
     * The key's columns of the acta when the signer's own key signed the challenge; null otherwise.
     *
     * @param  array<mixed>  $response
     * @return array<string, mixed>|null
     */
    private function keyEvidence(string $pendingId, PendingSigning $pending, array $response): ?array
    {
        $challenge = $this->challenge($pending);
        $userId = $pending->signer->userId;

        if ($userId !== null) {
            $user = User::query()->find($userId);
            $record = $user === null ? null : $this->accountKeys->verify($user, $this->accountKeys->options($user, $challenge), $response);

            return $record === null ? null : [
                'key_credential_id' => Base64UrlSafe::encodeUnpadded($record->publicKeyCredentialId),
                'key_public_key' => Base64UrlSafe::encodeUnpadded($record->credentialPublicKey),
                // An account's handle is binary (an HMAC): kept in base64url.
                'key_user_handle' => Base64UrlSafe::encodeUnpadded($record->userHandle),
                'assertion' => $response,
                'key_rp_id' => Passkeys::relyingPartyId(),
                'key_origin' => self::origin($response),
            ];
        }

        $signed = $this->keys->verifyBound(self::context($pendingId), $challenge, $response);

        return $signed === null || $signed->employeeId !== $pending->signer->employeeId ? null : [
            'key_credential_id' => $signed->credentialId,
            'key_public_key' => $signed->publicKey,
            'key_user_handle' => $signed->userHandle,
            'assertion' => $response,
            'key_rp_id' => config()->string('fortify.passkeys.relying_party_id'),
            'key_origin' => self::origin($response),
        ];
    }

    /**
     * Writes the acta and the module's acknowledgement together when the module still gives the same document.
     *
     * @param  array<string, mixed>  $evidence  the acta's columns of how it was signed
     * @param  Closure(string, SignableDocument): bool  $apply
     *
     * @throws LogicException when two modules hand out the document's kind
     */
    private function conclude(PendingSigning $pending, SignatureMethod $method, array $evidence, Closure $apply): SignatureResult
    {
        if (! $this->unchanged($pending)) {
            return new SignatureResult('changed', null);
        }

        try {
            $signature = DB::transaction(function () use ($pending, $method, $evidence, $apply): Signature {
                $signature = $this->record($pending, $method, $evidence);

                return $apply($signature->id, $pending->document) ? $signature : throw new DocumentWithdrawn;
            });
        } catch (DocumentWithdrawn) {
            return new SignatureResult('changed', null);
        }

        Log::info('signatures.recorded', ['signature_id' => $signature->id, 'kind' => $signature->kind, 'method' => $signature->method->value]);

        return new SignatureResult('signed', $signature->id);
    }

    /**
     * @throws InvalidArgumentException for a stroke on a document signed without one
     */
    private static function ensureStroke(SignableDocument $document, ?Stroke $stroke): void
    {
        if ($stroke !== null && ! $document->withStroke) {
            throw new InvalidArgumentException('This document is signed without a stroke.');
        }
    }

    /**
     * The name of that moment, read as the person's own portal reads it: a profile still incomplete (no area, job or center)
     * signs too. An acta needs a name, so a person whose roster never gave one does not sign.
     *
     * @throws InvalidArgumentException for a person outside the company or without a name
     */
    private function personName(string $employeeId): string
    {
        return $this->people->find($employeeId)->name ?? throw new InvalidArgumentException('Only a person of the company signs.');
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
        $now = $source instanceof SignableSource ? $source->find($document->kind, $document->reference, $pending->signer, $document->answer) : null;

        return $now !== null
            && Manifest::textSha256($now->text) === Manifest::textSha256($document->text)
            && $now->fileSha256 === $document->fileSha256;
    }

    /**
     * @param  array<string, mixed>  $evidence
     */
    private function record(PendingSigning $pending, SignatureMethod $method, array $evidence): Signature
    {
        $document = $pending->document;
        $signature = new Signature([
            'tenant_id' => $this->tenant->id(),
            'signer_employee_id' => $pending->signer->employeeId,
            'signer_user_id' => $pending->signer->userId,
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
            'method' => $method,
            ...$evidence,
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
     * The origin the key's answer was given at (its client data), already checked by the key's verification.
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
        return Manifest::hash($this->tenant->id(), $pending->signer, $pending->signerName, $pending->document, $pending->stroke, $pending->signatureId);
    }

    private static function context(string $pendingId): string
    {
        return 'signatures:'.$pendingId;
    }
}
