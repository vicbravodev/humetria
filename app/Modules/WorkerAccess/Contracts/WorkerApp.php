<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Contracts;

use App\Modules\WorkerAccess\Data\WorkerAppProof;
use App\Modules\WorkerAccess\Data\WorkerAppSigner;
use Carbon\CarbonImmutable;

/**
 * The phone of the app whose session holds in this request (routes behind the `worker.app` alias): another module asks here
 * who marks or accepts, gives the phone a challenge for one purpose and checks that the phone signed it (contract
 * docs/api/marcar.md). Each purpose (`mark`, `agreement`) is signed as `{purpose}:` and the 32 raw bytes of its challenge, so
 * a signature asked for one thing serves no other.
 */
interface WorkerApp
{
    /** The person and the phone of the session of this request; null on a request without one. */
    public function current(): ?WorkerAppSigner;

    /**
     * A challenge for `$purpose`, good once for 60 seconds and only for the phone of this session.
     *
     * @return array{challenge: string, expiresAt: CarbonImmutable}
     */
    public function challenge(string $purpose): array;

    /**
     * Whether the phone of this session signed `{purpose}:` and the challenge issued to it for `$purpose`, which is spent either
     * way: `signed`; `challenge_expired` for a challenge not issued to it for `$purpose`, used or past its 60 seconds;
     * `signature_invalid` for a signature its key did not make (contract §1).
     *
     * @return 'signed'|'challenge_expired'|'signature_invalid'
     */
    public function verify(string $purpose, string $challenge, string $signature): string;

    /**
     * The phone of this session, when its key signed `{purpose}:` and `$bytes`: a challenge the caller drew and spends once
     * itself (an acta's hash); null otherwise.
     */
    public function proof(string $purpose, string $bytes, string $signature): ?WorkerAppProof;
}
