<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Jobs\SendOfferExpiring;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use App\Support\BusinessDays;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Each morning (C-20), reminds the candidate of each offer sent that runs out on the second business day from today, on the
 * company's clock, once. RH picks any day for it to run out, so the reminder takes every day after the first business day up
 * to the end of the second: an offer that runs out on a weekend or a rest day goes with those of the next business day. The demo
 * company is left out.
 */
final readonly class RemindExpiringOffers
{
    public function __construct(private Companies $companies, private DemoCompanies $demos) {}

    /**
     * @return int how many offers were reminded.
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

        Log::info('recruitment.offers_reminded', ['reminded' => $reminded]);

        return $reminded;
    }

    private function remind(string $tenantId): int
    {
        $reminded = 0;

        foreach ($this->due()->get(['id']) as $due) {
            // Marked before it is queued, and only if no other run marked it first: never two reminders.
            if (Offer::query()->whereKey($due->id)->whereNull('expiry_reminded_at')->update(['expiry_reminded_at' => now()]) === 1) {
                SendOfferExpiring::dispatch($tenantId, $due->id);
                $reminded++;
            }
        }

        return $reminded;
    }

    /** @return Builder<Offer> */
    private function due(): Builder
    {
        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->startOfDay();

        return Offer::query()->where('status', OfferStatus::Sent)->whereNull('expiry_reminded_at')
            ->where('expires_at', '>=', BusinessDays::add($today, 1)->addDay()->utc())->where('expires_at', '<', BusinessDays::add($today, 2)->addDay()->utc());
    }
}
