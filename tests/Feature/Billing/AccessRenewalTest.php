<?php

declare(strict_types=1);

use App\Modules\Billing\Contracts\AccessRenewals;
use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Billing\Models\Statement;
use App\Modules\Billing\Support\AccessRenewal;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;

mutates(AccessRenewal::class);

beforeEach(fn () => $this->travelTo('2026-12-05 18:00 UTC'));

it('says whether the renewal moves the access of a company past the date it has', function (array $plan, string $endsAt, bool $renews): void {
    [$tenant] = statementCompany($plan);

    expect(resolve(AccessRenewals::class)->renewsPast($tenant->id, CarbonImmutable::parse($endsAt)))->toBe($renews);
})->with([
    'active, ends with the month' => [[], '2027-01-01 06:00 UTC', true],
    'active, ends with the days of grace' => [[], '2027-01-04 06:00 UTC', true],
    'active, a date set by hand far away' => [[], '2027-12-31 06:00 UTC', true],
    'active, the evening of the last day of the month there is not yet the next month' => [[], '2027-02-01 05:59 UTC', true],
    'active, with a negotiated start inside the month it ends' => [['starts_on' => '2027-01-02', 'renews_on' => '2027-02-01'], '2027-01-04 06:00 UTC', true],
    'starts the month after it ends' => [['starts_on' => '2027-02-01', 'renews_on' => '2027-03-01'], '2027-01-04 06:00 UTC', false],
    'starts the day it ends' => [['starts_on' => '2027-01-01', 'renews_on' => '2027-02-01'], '2027-01-01 06:00 UTC', false],
    'cancelled at the cut it ends with' => [['status' => SubscriptionStatus::CancelScheduled, 'renews_on' => '2027-01-01'], '2027-01-01 06:00 UTC', false],
    'cancelled at a cut before it ends' => [['status' => SubscriptionStatus::CancelScheduled, 'renews_on' => '2027-01-01'], '2027-01-04 06:00 UTC', false],
    'cancelled at the cut, but its access ends before it' => [['status' => SubscriptionStatus::CancelScheduled, 'renews_on' => '2027-01-01'], '2026-12-20 06:00 UTC', true],
    'cancelled at a later cut' => [['status' => SubscriptionStatus::CancelScheduled, 'renews_on' => '2027-02-01'], '2027-01-04 06:00 UTC', true],
    'past due' => [['status' => SubscriptionStatus::PastDue], '2027-01-04 06:00 UTC', false],
    'in trial' => [['status' => SubscriptionStatus::Trial], '2027-01-04 06:00 UTC', false],
    'ended' => [['status' => SubscriptionStatus::Ended], '2027-01-04 06:00 UTC', false],
]);

it('does not renew a company with a statement past due, and does one with a statement still in its days to pay', function (string $issuedAt, bool $renews): void {
    [$tenant] = statementCompany();
    [$other] = statementCompany();
    Statement::factory()->issued()->create(['tenant_id' => $tenant->id, 'period_start' => '2026-11-01', 'period_end' => '2026-12-01', 'issued_at' => $issuedAt]);

    expect(resolve(AccessRenewals::class)->renewsPast($tenant->id, CarbonImmutable::parse('2027-01-04 06:00 UTC')))->toBe($renews)
        ->and(resolve(AccessRenewals::class)->renewsPast($other->id, CarbonImmutable::parse('2027-01-04 06:00 UTC')))->toBeTrue();
})->with(['past due today' => ['2026-11-20 18:00 UTC', false], 'due a second later' => ['2026-11-20 18:00:01 UTC', true]]);

it('does not renew a company with no subscription', function (): void {
    expect(resolve(AccessRenewals::class)->renewsPast(Tenant::factory()->create()->id, CarbonImmutable::parse('2027-01-04 06:00 UTC')))->toBeFalse();
});
