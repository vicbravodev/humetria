<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Contracts;

use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;

/**
 * A module that asks for documents to be signed: it hands each one over already put together and records the acknowledgement
 * with the acta's id. Each one is tagged `TAG` in its module's provider.
 */
interface SignableSource
{
    public const string TAG = 'signatures.sources';

    /**
     * The kinds of document it hands out, each with the module's prefix (`disclosure.policy`).
     *
     * @return list<string>
     */
    public function kinds(): array;

    /**
     * The document as `$signer` would sign it now, with `$answer` written into its text; null when it was not asked of that
     * signer or the answer is not valid (so `find` also authorizes).
     *
     * @param  array<string, scalar>  $answer
     */
    public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument;

    /**
     * Records the module's acknowledgement with the acta's id, inside the acta's own transaction; false when the document is
     * no longer in force (and nothing is kept).
     */
    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool;

    /**
     * The documents waiting for `$signer`'s signature.
     *
     * @return list<SignableDocument>
     */
    public function pendingFor(Signer $signer): array;

    /** How many signatures the company is waiting for. */
    public function pendingCount(): int;

    /** The permission with which RH prints someone else's actas of this module (`manage-disclosure`, `manage-telework`…). */
    public function ability(): string;

    /**
     * Whether the account `$userId`, who has `ability()` and did not sign it, may print the acta of `$kind` and `$reference`:
     * the record must still be one of the module's, of a center the module's own pages let that account see. False answers
     * 404, as those pages do. The signer always prints their own acta without asking.
     */
    public function mayPrint(string $kind, string $reference, int $userId): bool;
}
