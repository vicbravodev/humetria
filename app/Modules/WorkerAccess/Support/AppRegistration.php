<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\WorkerAccess\Models\WorkerCredential;

/** A phone just registered, and the session it opened with. */
final readonly class AppRegistration
{
    /** @param  array{token: string, idleMinutes: int, expiresAt: string}  $session */
    public function __construct(public WorkerCredential $key, public array $session) {}
}
