<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Data;

/**
 * A signature of a challenge the caller built (the fingerprint of what is signed), with what it takes to verify it again
 * later even if the key is revoked or deleted: the key's WebAuthn credential id and public key (base64url COSE) and the
 * user handle it was linked with.
 */
final readonly class BoundSignature
{
    public function __construct(
        public string $credentialId,
        public string $employeeId,
        public string $publicKey,
        public string $userHandle,
    ) {}
}
