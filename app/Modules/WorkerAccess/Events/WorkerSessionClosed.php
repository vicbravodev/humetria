<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Events;

/**
 * The person closed their session in this browser («Salir», «No soy»): whatever another module keeps of them in the session goes
 * with it. Dispatched in the request that closes it; no ids, the person is already gone.
 */
final readonly class WorkerSessionClosed {}
