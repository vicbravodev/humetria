<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Jobs\SendInterviewReminder;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Each morning (C-20), reminds the candidate of each interview of tomorrow, on the company's clock, that was not cancelled:
 * once, as `reminded_at` keeps it, until RescheduleInterview clears it. The demo company, or one without Reclutamiento, is left out.
 */
final readonly class RemindInterviews
{
    public function __construct(private Companies $companies, private DemoCompanies $demos) {}

    /**
     * @return int how many interviews were reminded.
     */
    public function handle(): int
    {
        $reminded = 0;

        foreach ($this->due()->withoutGlobalScopes()->distinct()->orderBy('tenant_id')->get(['tenant_id']) as $company) {
            $tenantId = $company->tenant_id;

            if ($this->demos->isDemo($tenantId)) {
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

        Log::info('recruitment.interviews_reminded', ['reminded' => $reminded]);

        return $reminded;
    }

    private function remind(string $tenantId): int
    {
        $reminded = 0;

        foreach ($this->due()->get(['id']) as $due) {
            // Marked before it is queued, and only if no other run marked it first: never two reminders.
            if (Interview::query()->whereKey($due->id)->whereNull('reminded_at')->update(['reminded_at' => now()]) === 1) {
                SendInterviewReminder::dispatch($tenantId, $due->id);
                $reminded++;
            }
        }

        return $reminded;
    }

    /** @return Builder<Interview> */
    private function due(): Builder
    {
        $tomorrow = CarbonImmutable::now(config()->string('app.display_timezone'))->addDay();

        return Interview::query()->whereNull('cancelled_at')->whereNull('reminded_at')
            ->where('starts_at', '>=', $tomorrow->startOfDay()->utc())->where('starts_at', '<', $tomorrow->addDay()->startOfDay()->utc());
    }
}
