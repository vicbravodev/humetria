<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Jobs\RemindRequisition;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Each day, reminds whoever approves requisitions of each one that has waited REMIND_AFTER_DAYS without an answer, once:
 * the requisition keeps when it was reminded and is never reminded again. A demo company, or one without Reclutamiento,
 * is left out.
 */
final readonly class RemindPendingRequisitions
{
    public const int REMIND_AFTER_DAYS = 5;

    public function __construct(private Companies $companies, private DemoCompanies $demos) {}

    /**
     * @return int how many requisitions were reminded.
     */
    public function handle(): int
    {
        $reminded = 0;

        foreach ($this->due()->withoutGlobalScopes()->distinct()->orderBy('tenant_id')->pluck('tenant_id') as $tenantId) {
            if (! is_string($tenantId) || $this->demos->isDemo($tenantId)) {
                continue;
            }

            try {
                // Each in its own company, as the system.
                Context::scope(function () use ($tenantId, &$reminded): void {
                    if (! $this->companies->enter($tenantId)->stopped('recruitment')) {
                        $reminded += $this->remind($tenantId);
                    }
                }, ['user_id' => null]);
            } catch (Throwable $failure) {
                // One company's failure never keeps the others' reminders from going out.
                report($failure);
            }
        }

        Log::info('recruitment.requisitions_reminded', ['reminded' => $reminded]);

        return $reminded;
    }

    private function remind(string $tenantId): int
    {
        $now = now();
        $due = $this->due()->get();

        foreach ($due as $requisition) {
            $requisition->update(['reminded_at' => $now]);
            RemindRequisition::dispatch($tenantId, $requisition->id, intdiv($now->getTimestamp() - $requisition->created_at->getTimestamp(), 86_400));
        }

        return $due->count();
    }

    /** @return Builder<Requisition> */
    private function due(): Builder
    {
        return Requisition::query()->where('status', RequisitionStatus::Pending)->whereNull('reminded_at')->where('created_at', '<=', now()->subDays(self::REMIND_AFTER_DAYS));
    }
}
