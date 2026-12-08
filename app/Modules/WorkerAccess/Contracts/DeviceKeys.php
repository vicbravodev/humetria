<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Contracts;

/**
 * The math of a phone's key, with no database: whether a public key kept elsewhere (an acta's copy) signed a message. The key is
 * P-256, SPKI DER in base64url; the signature, r‖s of 64 bytes in base64url, as the app sends it.
 */
interface DeviceKeys
{
    /** False for a key or a signature that is not one, and for any that does not verify. */
    public function verifies(string $publicKey, string $message, string $signature): bool;
}
