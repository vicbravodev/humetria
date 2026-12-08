<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\WorkerAccess\Contracts\DeviceKeys;

final readonly class OpenSslDeviceKeys implements DeviceKeys
{
    public function verifies(string $publicKey, string $message, string $signature): bool
    {
        $key = DeviceKeyCrypto::publicKeyFrom($publicKey);

        return $key !== null && DeviceKeyCrypto::verifies($key, $message, $signature);
    }
}
