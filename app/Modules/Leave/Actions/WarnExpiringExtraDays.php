<?php

declare(strict_types=1);

namespace App\Modules\Leave\Actions;

use App\Modules\Leave\Jobs\SendDaysExpiring;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Support\Balances;
use App\Modules\Leave\Support\PeriodWindow;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Illuminate\Support\Facades\Log;

/**
 * Warns, in the current company, whoever has extra days of a period that expire within LEAVE_EXPIRING_NOTICE_DAYS (criterio
 * C-14), today included: once per period, marked before the notice is queued so two runs never warn twice. Days already used
 * or taken off are not counted; a period with none left warns nobody.
 */
final readonly class WarnExpiringExtraDays
{
    public function __construct(private CurrentTenant $tenant) {}

    /** @return int how many people were warned */
    public function handle(): int
    {
        $today = PeriodWindow::today();
        $periods = LeaveEntitlement::query()->where('extra_days', '>', 0)->whereNull('extra_expiry_warned_at')
            ->whereBetween('extra_expires_on', [$today->toDateString(), $today->addDays(config()->integer('leave.expiring_notice_days'))->toDateString()])
            ->get(['id', 'employee_id']);
        $warned = 0;

        foreach ($periods as $period) {
            $days = self::extraLeft($period->employee_id, $period->id);

            if ($days === 0 || LeaveEntitlement::query()->whereKey($period->id)->whereNull('extra_expiry_warned_at')->update(['extra_expiry_warned_at' => now()]) === 0) {
                continue;
            }

            SendDaysExpiring::dispatch($this->tenant->id(), $period->id)->delay(PortalNotice::morning(config()->string('app.display_timezone')));
            Log::info('leave.extra_days_expiring', ['entitlement_id' => $period->id, 'employee_id' => $period->employee_id, 'days' => $days]);
            $warned++;
        }

        return $warned;
    }

    /** The extra days a period of a person has left. */
    public static function extraLeft(string $employeeId, string $entitlementId): int
    {
        foreach (Balances::of([$employeeId])[$employeeId] ?? [] as $balance) {
            if ($balance->entitlementId === $entitlementId) {
                return $balance->extraLeft;
            }
        }

        return 0;
    }
}
