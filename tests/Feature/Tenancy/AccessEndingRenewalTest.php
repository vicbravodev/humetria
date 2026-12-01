<?php

declare(strict_types=1);

use App\Modules\Billing\Actions\RenewSubscriptions;
use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Billing\Models\Statement;
use App\Modules\Tenancy\Actions\WarnAccessEnding;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Notifications\AccessEnding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

mutates(WarnAccessEnding::class);

beforeEach(fn () => Notification::fake());

/**
 * Lives the days of a company between two dates, renewal at 2:00 and notices at 9:00 in Mexico City, as the schedule runs them.
 *
 * @return list<string> the days its owner was told that the access ends.
 */
function daysWarned(string $from, string $to): array
{
    $days = [];

    for ($day = CarbonImmutable::parse($from, 'America/Mexico_City'); $day->toDateString() <= $to; $day = $day->addDay()) {
        test()->travelTo($day->setTime(2, 0)->utc());
        resolve(RenewSubscriptions::class)->handle();
        test()->travelTo($day->setTime(9, 0)->utc());

        if (resolve(WarnAccessEnding::class)->handle() === 1) {
            $days[] = $day->toDateString();
        }
    }

    return $days;
}

it('says nothing, any day of the month, to a company whose subscription renews itself', function (): void {
    test()->travelTo('2026-12-01 10:00:00');
    [$tenant] = statementCompany();
    memberOf($tenant, TenantRole::Owner);
    $tenant->update(['active_until' => '2027-01-01 06:00:00']);

    expect(daysWarned('2026-12-01', '2027-02-05'))->toBe([]);
    Notification::assertNothingSent();
});

it('warns seven days and one day before, as before, a company whose subscription does not renew itself', function (array $plan, bool $overdue, string $activeUntil, array $days): void {
    test()->travelTo('2026-12-01 10:00:00');
    [$tenant] = statementCompany($plan);
    $owner = memberOf($tenant, TenantRole::Owner);
    $tenant->update(['active_until' => $activeUntil]);

    if ($overdue) {
        Statement::factory()->issued()->create(['tenant_id' => $tenant->id, 'period_start' => '2026-10-01', 'period_end' => '2026-11-01', 'issued_at' => '2026-10-01 10:00:00']);
    }

    expect(daysWarned('2026-12-01', '2027-01-10'))->toBe($days);
    Notification::assertSentToTimes($owner, AccessEnding::class, 2);
})->with([
    'cancelled at the cut' => [['status' => SubscriptionStatus::CancelScheduled, 'renews_on' => '2027-01-01'], false, '2026-12-01 06:00:00', ['2026-12-24', '2026-12-30']],
    'cancelled after the days of grace were given' => [['status' => SubscriptionStatus::CancelScheduled, 'renews_on' => '2027-01-01'], false, '2027-01-04 06:00:00', ['2026-12-27', '2027-01-02']],
    'with a statement past due' => [[], true, '2027-01-04 06:00:00', ['2026-12-27', '2027-01-02']],
    'marked past due' => [['status' => SubscriptionStatus::PastDue], false, '2027-01-04 06:00:00', ['2026-12-27', '2027-01-02']],
    'in trial' => [['status' => SubscriptionStatus::Trial], false, '2027-01-04 06:00:00', ['2026-12-27', '2027-01-02']],
    'ended' => [['status' => SubscriptionStatus::Ended], false, '2027-01-04 06:00:00', ['2026-12-27', '2027-01-02']],
    'starts after it ends' => [['starts_on' => '2027-02-01', 'renews_on' => '2027-03-01'], false, '2027-01-04 06:00:00', ['2026-12-27', '2027-01-02']],
]);

it('warns late a company that falls behind inside the last seven days', function (): void {
    test()->travelTo('2026-12-01 10:00:00');
    [$tenant] = statementCompany();
    memberOf($tenant, TenantRole::Owner);
    $tenant->update(['active_until' => '2027-01-04 06:00:00']);
    // Fifteen days after being issued, on 29 December, it is past due.
    Statement::factory()->issued()->create(['tenant_id' => $tenant->id, 'period_start' => '2026-11-01', 'period_end' => '2026-12-01', 'issued_at' => '2026-12-14 10:00:00']);

    expect(daysWarned('2026-12-20', '2027-01-05'))->toBe(['2026-12-29', '2027-01-02']);
});
