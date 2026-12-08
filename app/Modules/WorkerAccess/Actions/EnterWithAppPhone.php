<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Actions;

use App\Modules\WorkerAccess\Enums\KeyKind;
use App\Modules\WorkerAccess\Exceptions\WorkerApiError;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use App\Modules\WorkerAccess\Support\DeviceKeyCrypto;
use App\Modules\WorkerAccess\Support\PortalPeople;
use App\Modules\WorkerAccess\Support\PortalPerson;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Opens a session of the app for the phone that signed `session:` and the challenge. Only a signature that verifies against the
 * saved key learns that the key no longer works (`key_unusable`); anything else is `signature_invalid`.
 */
final readonly class EnterWithAppPhone
{
    public function __construct(private PortalPeople $people) {}

    /**
     * @param  string  $challenge  the 32 raw bytes of the challenge issued for this phone
     * @return array{session: array{token: string, idleMinutes: int, expiresAt: string}, person: PortalPerson}
     *
     * @throws WorkerApiError
     */
    public function handle(string $deviceKeyId, string $challenge, string $signature): array
    {
        $key = WorkerCredential::query()->where('kind', KeyKind::Device)->where('credential_id', "device:{$deviceKeyId}")->first();
        $publicKey = $key === null ? null : DeviceKeyCrypto::publicKeyFrom($key->public_key);

        if ($key === null || $publicKey === null || ! DeviceKeyCrypto::verifies($publicKey, "session:{$challenge}", $signature)) {
            throw new WorkerApiError('signature_invalid', 422);
        }

        $person = $this->people->find($key->employee_id);

        if ($key->revoked_at !== null || $person === null || ! $person->active) {
            throw new WorkerApiError('key_unusable', 401);
        }

        $session = AppSessions::open($key);
        $key->update(['last_used_at' => CarbonImmutable::now()]);
        Log::info('worker_access.app_entered', ['key_id' => $key->id, 'employee_id' => $person->id]);

        return ['session' => $session, 'person' => $person];
    }
}
