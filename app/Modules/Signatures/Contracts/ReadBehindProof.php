<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Contracts;

/**
 * A SignableSource whose own page in the person's pages opens only behind a recent proof that it is them (`worker.proof`):
 * its document to sign and its actas open there behind one too, so the signing pages never show what the module's page hides.
 * Signing takes none: the key is the proof.
 */
interface ReadBehindProof {}
