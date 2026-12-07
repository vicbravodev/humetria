<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Listeners;

use App\Modules\Attendance\Jobs\SyncOvertime;
use App\Modules\Attendance\Support\OvertimeRules;
use App\Modules\Organization\Events\EmployeeMoved;
use App\Modules\Tenancy\Contracts\Companies;

/**
 * A person moved to another center may now be in another zone, which cuts their weeks elsewhere: their days with overtime
 * (criterio 2.10) are synced from their first mark. Only while someone has to authorize.
 */
final readonly class SyncOnMove
{
    public function __construct(private Companies $companies) {}

    public function handle(EmployeeMoved $event): void
    {
        $this->companies->enter($event->tenantId);

        if (OvertimeRules::anyRequires()) {
            SyncOvertime::dispatch($event->tenantId, [$event->employeeId]);
        }
    }
}
