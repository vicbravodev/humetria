<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Enums;

/** What a key of a person is: a passkey of the web portal (WebAuthn) or the key of the phone with the app (criterio 5.1). */
enum KeyKind: string
{
    case Passkey = 'passkey';
    case Device = 'device';
}
