<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Contracts\AccessRenewals;
use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Billing\Models\Statement;
use App\Modules\Billing\Models\Subscription;
use Carbon\CarbonImmutable;

/**
 * How far the renewal of a month takes the access of a company (D2): one that owes nothing past due keeps it to the 4th of the next
 * month (its cut and the days of grace), so the renewal of the 1st finds it open whatever the hour it runs. A plan that ends at the
 * next cut gets no days beyond it; one marked past due, with a statement past due, in trial, ended or not started lets it run out.
 */
final readonly class AccessRenewal implements AccessRenewals
{
    /** The days after the cut a company up to date keeps its access while the month is renewed. */
    private const int GRACE_DAYS = 3;

    /** Until when the renewal of the month that starts that day (a plain date) gives access; null when it gives none. */
    public function until(Subscription $subscription, CarbonImmutable $start): ?CarbonImmutable
    {
        $cut = $start->addMonth();
        $cancelled = $subscription->status === SubscriptionStatus::CancelScheduled;

        if (! $subscription->status->isPaying()
            || ($cancelled && $subscription->renews_on->lessThanOrEqualTo($start))
            || $subscription->starts_on->greaterThanOrEqualTo($cut)
            || Statement::query()->overdue(CarbonImmutable::now())->where('statements.tenant_id', $subscription->tenant_id)->exists()) {
            return null;
        }

        $until = $cancelled && $subscription->renews_on->lessThanOrEqualTo($cut) ? $cut : $cut->addDays(self::GRACE_DAYS);

        return CarbonImmutable::parse($until->toDateString(), config()->string('app.display_timezone'))->utc();
    }

    public function renewsPast(string $tenantId, CarbonImmutable $endsAt): bool
    {
        $subscription = Subscription::query()->where('tenant_id', $tenantId)->first();

        if ($subscription === null) {
            return false;
        }

        // The last renewal that runs before the access ends is the one of the month its last moment falls in.
        $last = $endsAt->setTimezone(config()->string('app.display_timezone'))->subMicrosecond()->startOfMonth();

        return $this->until($subscription, CarbonImmutable::parse($last->toDateString()))?->greaterThan($endsAt) === true;
    }
}
