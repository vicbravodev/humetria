<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Enums;

/** What signed a mark made without a connection: the person's passkey, the key of the device (plan B), or the key of the app's phone. */
enum SignerType: string
{
    case Passkey = 'passkey';
    case DeviceKey = 'device_key';
    case AppKey = 'app_key';
}
