<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Modules\Attendance\Jobs\SyncOvertime;
use App\Modules\Attendance\Support\OvertimeRules;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Every night (routes/console.php): the last five weeks of each company with Asistencia where the company or a center asks
 * to authorize overtime (criterio 2.10) are brought up to the marks (SyncOvertime), so a day that changed without a
 * correction, as a mark added live, is in the queue by the next morning. Nobody asking it, nothing is queued.
 */
final readonly class DispatchOvertimeSync
{
    private const int WEEKS = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private Companies $companies) {}

    /** @return int how many companies were queued */
    public function handle(): int
    {
        $from = CarbonImmutable::now()->subWeeks(self::WEEKS)->toDateString();
        $queued = 0;

        foreach (CloseDays::companies() as $tenantId) {
            try {
                Context::scope(function () use ($tenantId, $from, &$queued): void {
                    if (! $this->companies->enter($tenantId)->stopped('attendance') && OvertimeRules::anyRequires()) {
                        SyncOvertime::dispatch($tenantId, null, $from);
                        $queued++;
                    }
                }, ['user_id' => null]);
            } catch (Throwable $failure) {
                // One company's failure never keeps the others from being queued.
                report($failure);
            }
        }

        if ($queued > 0) {
            Log::info('attendance.overtime_sync_dispatched', ['companies' => $queued]);
        }

        return $queued;
    }
}
