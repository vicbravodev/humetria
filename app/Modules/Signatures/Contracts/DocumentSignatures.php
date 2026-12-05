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
     * Records the acta when the key of the person who began signed its hash and the module still gives the same document.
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
