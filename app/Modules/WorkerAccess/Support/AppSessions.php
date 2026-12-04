<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;

/**
 * The session of the app: a Sanctum token owned by the key of the phone, one per phone. It ends after the idle minutes and
 * the absolute hours of every person's session; who holds it is judged by RequireAppSession in each request.
 */
final class AppSessions
{
    /** @return array{token: string, idleMinutes: int, expiresAt: string} */
    public static function open(WorkerCredential $key): array
    {
        $expiresAt = CarbonImmutable::now()->addHours(config()->integer('worker_access.session.absolute_hours'));
        $key->tokens()->delete();

        return [
            'token' => $key->createToken('app', ['*'], $expiresAt)->plainTextToken,
            'idleMinutes' => config()->integer('worker_access.session.idle_minutes'),
            'expiresAt' => $expiresAt->toIso8601ZuluString(),
        ];
    }
}
