<?php

declare(strict_types=1);

namespace App\Modules\Leave\Actions;

use App\Modules\Leave\Enums\EntryKind;
use App\Modules\Leave\Enums\Tranche;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveEntry;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Leave\Support\Balances;
use App\Modules\Leave\Support\EmployeeLock;
use App\Modules\Leave\Support\PeriodBalance;
use App\Modules\Leave\Support\PeriodWindow;
use App\Modules\Leave\Support\PolicyTerms;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Grants the period of one year of service, whole, on its anniversary (criterio C-03): the period with the name and the
 * terms of the policy of that day (criterio C-15) and its window (criterios C-09 and C-11), and the entries that put its
 * days in the ledger, with its annual statement (criterio C-10). Never a second period for the same year of service
 * (criterio C-21).
 */
final readonly class GrantEntitlement
{
    public function __construct(private CurrentTenant $tenant) {}

    /**
     * @return LeaveEntitlement|null null when that year of service already has its period
     */
    public function handle(string $employeeId, int $years, CarbonImmutable $anniversary, PolicyTerms $terms): ?LeaveEntitlement
    {
        $capped = [];
        $period = DB::transaction(function () use ($employeeId, $years, $anniversary, $terms, &$capped): ?LeaveEntitlement {
            EmployeeLock::of($employeeId);

            // That year of the current relation (one of an earlier relation came before its start), or that very day.
            if (LeaveEntitlement::query()->where('employee_id', $employeeId)->where(fn ($query) => $query->where('anniversary_on', $anniversary->toDateString())
                ->orWhere(fn ($query) => $query->where('years_of_service', $years)->where('anniversary_on', '>', $anniversary->subYearsNoOverflow($years)->toDateString())))->exists()) {
                return null;
            }

            $capped = $terms->carryoverCap === null ? [] : $this->cap($employeeId, $terms->carryoverCap);

            $days = $terms->daysFor($years, $anniversary);
            $window = PeriodWindow::of($anniversary);
            $period = LeaveEntitlement::query()->create([
                'tenant_id' => $this->tenant->id(),
                'employee_id' => $employeeId,
                'years_of_service' => $years,
                'anniversary_on' => $anniversary->toDateString(),
                'leave_policy_id' => $terms->policyId,
                'policy_name' => $terms->name,
                'premium_percent' => $terms->premiumPercent,
                'statutory_days' => $days['statutory'],
                'extra_days' => $days['extra'],
                'granted_on' => PeriodWindow::today()->toDateString(),
                'enjoy_by' => $window->enjoyBy->toDateString(),
                'prescribes_on' => $window->prescribesOn->toDateString(),
                'extra_expires_on' => $terms->extraExpiresMonths === null ? null : $anniversary->addMonthsNoOverflow($terms->extraExpiresMonths)->toDateString(),
                'source' => LeaveEntitlement::ANNIVERSARY,
            ]);

            foreach ([[Tranche::Statutory, $days['statutory']], [Tranche::Extra, $days['extra']]] as [$tranche, $granted]) {
                if ($granted > 0) {
                    LeaveEntry::query()->create([
                        'tenant_id' => $period->tenant_id, 'employee_id' => $employeeId, 'leave_entitlement_id' => $period->id,
                        'kind' => EntryKind::Granted, 'tranche' => $tranche, 'days' => $granted,
                    ]);
                }
            }

            // The statement of art. 81 comes with the period (criterio C-10).
            LeaveStatement::query()->create(['tenant_id' => $period->tenant_id, 'employee_id' => $employeeId, 'leave_entitlement_id' => $period->id, 'issued_at' => now()]);

            return $period;
        });

        foreach ($capped as $entitlementId => $days) {
            Log::info('leave.extra_days_expired', ['entitlement_id' => $entitlementId, 'employee_id' => $employeeId, 'days' => $days]);
        }

        if ($period !== null) {
            Log::info('leave.entitlement_granted', [
                'entitlement_id' => $period->id, 'employee_id' => $employeeId, 'years_of_service' => $years,
                'statutory_days' => $period->statutory_days, 'extra_days' => $period->extra_days,
            ]);
        }

        return $period;
    }

    /**
     * The policy's cap on the extra days that pass to the next period (criterio C-14): what the earlier periods have
     * unused over it lapses, from the oldest period on. Before the new period exists, so its own days never count.
     *
     * @return array<string, int> the days taken off, by period
     */
    private function cap(string $employeeId, int $cap): array
    {
        $periods = Balances::of([$employeeId])[$employeeId] ?? [];
        $excess = array_sum(array_map(fn (PeriodBalance $period): int => max(0, $period->extraLeft), $periods)) - $cap;
        $taken = [];

        foreach ($periods as $period) {
            $days = min($excess, $period->extraLeft);

            if ($days > 0) {
                LeaveEntry::query()->create([
                    'tenant_id' => $this->tenant->id(), 'employee_id' => $employeeId, 'leave_entitlement_id' => $period->entitlementId,
                    'kind' => EntryKind::Expired, 'tranche' => Tranche::Extra, 'days' => -$days,
                ]);
                $taken[$period->entitlementId] = $days;
                $excess -= $days;
            }
        }

        return $taken;
    }
}
