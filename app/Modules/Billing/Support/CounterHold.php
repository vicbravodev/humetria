<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\UsageCounter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The all-or-none hold of a bulk send on a meter's counter of the month: one conditional UPDATE, so of two launches for the last
 * of the quota the second is refused. Shared by the mail and WhatsApp quotas.
 */
final class CounterHold
{
    /**
     * Holds up to `$ceiling` (the whole `$limit` without one); the counter's quota always records `$limit`.
     *
     * @return int|null null when it held `$count`; otherwise what is left under the ceiling (nothing is held then).
     */
    public function take(string $tenantId, string $meter, int $count, int $limit, ?int $ceiling = null): ?int
    {
        $ceiling ??= $limit;
        $now = CarbonImmutable::now();
        $period = UsagePeriod::containing($now);

        UsageCounter::query()->insertOrIgnore([
            'id' => Str::uuid()->toString(),
            'tenant_id' => $tenantId,
            'meter' => $meter,
            'period_start' => $period->toDateString(),
            'used' => 0,
            'reserved' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $counter = UsageCounter::query()->where('tenant_id', $tenantId)->where('meter', $meter)->whereDate('period_start', $period->toDateString());
        $taken = (clone $counter)->whereRaw('"used" + "reserved" + ? <= ?', [$count, $ceiling])->increment('reserved', $count, ['quota' => $limit]);

        if ($taken > 0) {
            return null;
        }

        $current = (clone $counter)->first();

        return max(0, $ceiling - ($current->used ?? 0) - ($current->reserved ?? 0));
    }
}
