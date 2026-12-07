<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Listeners;

use App\Modules\Attendance\Support\PunchMemory;
use App\Modules\WorkerAccess\Events\WorkerSessionClosed;
use Illuminate\Contracts\Session\Session;

/** A session closed («Salir», «No soy») forgets who marked and who read their week in this browser: nobody may answer for them. */
final readonly class ForgetReaders
{
    public function __construct(private Session $session) {}

    public function handle(WorkerSessionClosed $event): void
    {
        PunchMemory::forgetEverybody($this->session);
    }
}
