<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Listeners;

use App\Modules\Attendance\Events\CorrectionResolved;
use App\Modules\Attendance\Jobs\SendCorrectionAnswer;
use App\Modules\Tenancy\Contracts\CurrentTenant;

/** RH answered a request to correct: the person is told by WhatsApp or email (the push goes apart, from Notifications). */
final readonly class TellCorrectionAnswer
{
    public function __construct(private CurrentTenant $tenant) {}

    public function handle(CorrectionResolved $event): void
    {
        SendCorrectionAnswer::dispatch($this->tenant->id(), $event->requestId);
    }
}
