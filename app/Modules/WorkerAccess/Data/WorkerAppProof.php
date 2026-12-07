<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Data;

/**
 * The phone of the app signed: whose key, its id (the one an acta keeps) and its public key as it is now (SPKI DER in
 * base64url), for the acta to keep a copy that verifies after the key is revoked.
 */
final readonly class WorkerAppProof
{
    public function __construct(
        public string $employeeId,
        public string $credentialId,
        public string $publicKey,
    ) {}
}
