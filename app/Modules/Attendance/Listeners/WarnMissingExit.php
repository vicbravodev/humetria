<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Listeners;

use App\Modules\Attendance\Events\DayClosed;
use App\Modules\Attendance\Jobs\SendMissingExit;
use App\Modules\Attendance\Models\MissingExitNotice;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\WorkerAccess\Data\PortalNotice;

/**
 * A day closed with no exit: the person is told once. The day closes again on every run of the nightly close, so it is claimed
 * first (one row per person and day) and only the run that claims it queues the notice.
 */
final readonly class WarnMissingExit
{
    public function __construct(private CurrentTenant $tenant, private Roster $roster, private Timezones $timezones) {}

    public function handle(DayClosed $event): void
    {
        if (! $event->missingEnd) {
            return;
        }

        $claim = MissingExitNotice::query()->createOrFirst(['employee_id' => $event->employeeId, 'date' => $event->date], ['tenant_id' => $this->tenant->id()]);

        if ($claim->wasRecentlyCreated) {
            // The nightly close: the message waits for the morning of the person's center.
            $center = $this->roster->find($event->employeeId)?->workCenterId;
            SendMissingExit::dispatch($this->tenant->id(), $claim->id)->delay(PortalNotice::morning($center === null ? $this->timezones->forTenant() : $this->timezones->forCenter($center)));
        }
    }
}
