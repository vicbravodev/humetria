<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Listeners;

use App\Modules\Attendance\Events\OfflineMarkAccepted;
use App\Modules\Attendance\Jobs\SyncOvertime;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Support\OvertimeRules;

/**
 * A mark made without a connection, once accepted, changes the person's days with overtime (criterio 2.10): they are synced
 * once it is committed, from a week before it. Only while someone has to authorize.
 */
final readonly class SyncOnOfflineMark
{
    public function handle(OfflineMarkAccepted $event): void
    {
        if (! OvertimeRules::anyRequires()) {
            return;
        }

        $mark = AttendanceMark::query()->findOrFail($event->markId);

        if ($mark->marked_at !== null) {
            SyncOvertime::dispatch($mark->tenant_id, [$event->employeeId], $mark->marked_at->subDays(SyncOnCorrection::DAYS_BEFORE)->toDateString());
        }
    }
}
