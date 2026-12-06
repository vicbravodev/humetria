<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Listeners;

use App\Modules\Attendance\Events\OvertimeNotAuthorized;
use App\Modules\Attendance\Jobs\SendOvertimeAnswer;
use App\Modules\Tenancy\Contracts\CurrentTenant;

/**
 * Days of a person passed to not authorized: they are told five minutes later, once for every decision RH takes meanwhile (a
 * person has one notice waiting). Only queues: it runs in the `finally` of the decision, and reads nothing.
 */
final readonly class TellOvertimeAnswer
{
    public function __construct(private CurrentTenant $tenant) {}

    public function handle(OvertimeNotAuthorized $event): void
    {
        SendOvertimeAnswer::dispatch($this->tenant->id(), $event->employeeId)->delay(SendOvertimeAnswer::DELAY);
    }
}
