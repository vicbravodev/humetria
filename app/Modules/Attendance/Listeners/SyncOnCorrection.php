<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Listeners;

use App\Modules\Attendance\Events\MarkCorrected;
use App\Modules\Attendance\Jobs\SyncOvertime;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Support\OvertimeRules;

/**
 * A correction, a mark added or one voided changes the person's days with overtime (criterio 2.10): they are synced once it
 * is committed, from a week before the older of the mark's old and new times (a void has no new one), so a day whose week
 * overflowed is counted again too. Only while someone has to authorize.
 */
final readonly class SyncOnCorrection
{
    public const int DAYS_BEFORE = 7; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function handle(MarkCorrected $event): void
    {
        if (! OvertimeRules::anyRequires()) {
            return;
        }

        $times = AttendanceMark::query()->whereKey(array_filter([$event->markId, $event->correctsMarkId]))->whereNotNull('marked_at')->orderBy('marked_at')->first(['tenant_id', 'marked_at']);

        if ($times?->marked_at !== null) {
            SyncOvertime::dispatch($times->tenant_id, [$event->employeeId], $times->marked_at->subDays(self::DAYS_BEFORE)->toDateString());
        }
    }
}
