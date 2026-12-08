<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Contracts;

use App\Modules\WorkerAccess\Data\SignedBy;
use Carbon\CarbonImmutable;

/**
 * The signature of the phone of a person's app on a mark made without a connection (contract docs/api/jornada.md §4), with no
 * session: the delivery may happen in the background, when the key cannot open one. Attendance rebuilds the challenge of the mark
 * and asks here whose phone signed it. Reading only: nothing written.
 */
interface AppPhoneSignatures
{
    /**
     * Whose phone, the one the app registered as `$deviceKeyId`, signed `offline:` and `$expected` (the 32 raw bytes of the
     * challenge of the mark). A phone removed after `$ticketIssuedAt` still verifies and carries its `revokedAt`; one removed at
     * that instant or before does not. Null for any answer that does not verify (one answer for every cause).
     *
     * @param  string  $signature  r‖s of 64 bytes in base64url
     */
    public function verifyOffline(string $deviceKeyId, string $expected, string $signature, CarbonImmutable $ticketIssuedAt): ?SignedBy;
}
