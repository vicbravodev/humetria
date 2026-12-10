<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\Actions\ForgetAppPushTokens;
use App\Modules\Notifications\Actions\ForgetSubscriptions;
use App\Modules\WorkerAccess\Events\WorkerAccessRevoked;

/**
 * RH revoked, reissued or the person disowned a key, or they left: their phones stop getting notices, though RH has no phone in
 * hand. Every web subscription of the person goes (a subscription names no key); of the installed app, the token of the key that
 * fell, or every one when their whole access fell. «Salir» and «¿No es usted?» do not come here: the phone gives its own
 * subscription or token up before it closes the session; if that fails for lack of network, the next notice reaches that phone
 * with the same fixed text and no data.
 */
final readonly class ForgetOnAccessRevoked
{
    public function __construct(private ForgetSubscriptions $forget, private ForgetAppPushTokens $forgetApp) {}

    public function handle(WorkerAccessRevoked $event): void
    {
        $this->forget->handle($event->employeeId, null, 'revoked');
        $this->forgetApp->handle($event->employeeId, $event->credentialId, 'revoked');
    }
}
