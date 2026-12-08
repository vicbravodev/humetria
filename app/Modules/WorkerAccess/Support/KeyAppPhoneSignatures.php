<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\WorkerAccess\Contracts\AppPhoneSignatures;
use App\Modules\WorkerAccess\Data\SignedBy;
use App\Modules\WorkerAccess\Enums\KeyKind;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** The phones of the app of the current company, by the id the app gave its key when it registered it (`device:{id}`). */
final readonly class KeyAppPhoneSignatures implements AppPhoneSignatures
{
    public function verifyOffline(string $deviceKeyId, string $expected, string $signature, CarbonImmutable $ticketIssuedAt): ?SignedBy
    {
        $key = WorkerCredential::query()
            ->where('kind', KeyKind::Device)
            ->where('credential_id', "device:{$deviceKeyId}")
            ->where(fn (Builder $revoked) => $revoked->whereNull('revoked_at')->orWhere('revoked_at', '>', $ticketIssuedAt))
            ->first();
        $publicKey = $key === null ? null : DeviceKeyCrypto::publicKeyFrom($key->public_key);

        return $key !== null && $publicKey !== null && DeviceKeyCrypto::verifies($publicKey, "offline:{$expected}", $signature)
            ? new SignedBy($key->id, $key->employee_id, $key->revoked_at)
            : null;
    }
}
