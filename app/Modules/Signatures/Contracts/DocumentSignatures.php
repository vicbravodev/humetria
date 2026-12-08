<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Contracts;

use App\Modules\Signatures\Data\PendingSignature;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\SignatureResult;
use App\Modules\Signatures\Data\Stroke;
use Closure;
use InvalidArgumentException;
use LogicException;

/**
 * Signing a document: it begins after the stroke (the challenge is the manifest's hash, which covers it) and completes with
 * the key's answer, leaving the acta.
 */
interface DocumentSignatures
{
    /**
     * Freezes the document, the person's name of this moment and the stroke for `signatures.pending_seconds`, and gives the
     * options for `navigator.credentials.get()` whose challenge is the manifest's hash.
     *
     * @throws InvalidArgumentException for a stroke on a document signed without one, or a person outside the company
     */
    public function beginWithWorkerKey(SignableDocument $document, string $employeeId, ?Stroke $stroke): PendingSignature;

    /**
     * As `beginWithWorkerKey`, for the person signing with the phone of their app: the options carry only `challenge`, the
     * manifest's hash in base64url, which the phone signs as `sign:` and its 32 bytes (`completeWithAppPhone`).
     *
     * @throws InvalidArgumentException for a stroke on a document signed without one, or a person outside the company
     */
    public function beginWithAppPhone(SignableDocument $document, string $employeeId, ?Stroke $stroke): PendingSignature;

    /**
     * As `complete`, with the signature of the phone of the app's session in this request (r‖s in base64url): it must be the
     * phone of the person who began; otherwise, or for a pending that is gone, it is `unverified` and nothing is written.
     *
     * @param  Closure(string, SignableDocument): bool  $apply  given the acta's id and the document signed
     *
     * @throws LogicException when two modules hand out the document's kind (a wiring error)
     */
    public function completeWithAppPhone(string $pendingId, string $signature, Closure $apply): SignatureResult;

    /**
     * As `beginWithWorkerKey`, for an account signing with one of its passkeys (laravel/passkeys); null when the account has
     * none (or does not exist): a password is not a signature.
     *
     * @throws InvalidArgumentException for a stroke on a document signed without one
     */
    public function beginWithAccountKey(SignableDocument $document, int $userId, ?Stroke $stroke): ?PendingSignature;

    /**
     * Records at once the acta of a person on the work center's tablet, with their badge: no challenge and no key, so the acta
     * is of medium level. Precondition: the caller already verified the badge's PIN (`WorkerBadges::verify`). The badge must
     * still be in use and belong to `$employeeId` (`WorkerBadges::stillValid`); otherwise, or for a malformed badge id, it is
     * `unverified`, nothing is written and `$apply` is not called. The module, asked again, must still give the same document
     * (else `changed`); `$apply` as in `complete`.
     *
     * @param  Closure(string, SignableDocument): bool  $apply  given the acta's id and the document signed
     *
     * @throws InvalidArgumentException for a document not signed on the tablet or without a stroke, or a person outside the company
     * @throws LogicException when two modules hand out the document's kind (a wiring error)
     */
    public function signWithBadge(SignableDocument $document, string $badgeId, string $employeeId, Stroke $stroke, Closure $apply): SignatureResult;

    /**
     * Records the acta when the key of the person (or account) who began signed its hash and the module still gives the same document.
     * `$apply` records the module's acknowledgement in the acta's own transaction, of the document as it was frozen when the
     * signature began (never another one); when it answers false nothing is kept.
     * A pending is taken once.
     *
     * @param  array<mixed>  $response  the browser's PublicKeyCredential as JSON
     * @param  Closure(string, SignableDocument): bool  $apply  given the acta's id and the document signed
     *
     * @throws LogicException when two modules hand out the document's kind (a wiring error)
     */
    public function complete(string $pendingId, array $response, Closure $apply): SignatureResult;
}
