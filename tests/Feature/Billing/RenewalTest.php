<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Billing\Actions\RenewSubscriptions;
use App\Modules\Billing\Enums\StatementStatus;
use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Billing\Models\Statement;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Tenancy\Enums\TenantStatus;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;

mutates(RenewSubscriptions::class);

beforeEach(function (): void {
    // 4:00 on 1 December in Mexico City.
    $this->travelTo('2026-12-01 10:00:00');
});

it('drafts the month of every company that pays, never issuing, with no author and the next renewal moved a month on', function (): void {
    [$tenant, $subscription] = statementCompany();

    $summary = resolve(RenewSubscriptions::class)->handle();

    $statement = Statement::query()->where('tenant_id', $tenant->id)->sole();
    expect($statement->status)->toBe(StatementStatus::Draft)
        ->and($statement->period_start->toDateString())->toBe('2026-12-01')
        ->and($statement->created_by)->toBeNull()
        ->and($subscription->refresh()->renews_on->toDateString())->toBe('2027-01-01')
        ->and($summary->drafted)->toBe(1)->and($summary->alreadyDrafted)->toBe(0);
});

it('changes nothing the second time it runs', function (): void {
    [$tenant, $subscription] = statementCompany();
    resolve(RenewSubscriptions::class)->handle();
    $first = Statement::query()->where('tenant_id', $tenant->id)->sole();

    $again = resolve(RenewSubscriptions::class)->handle();

    expect(Statement::query()->where('tenant_id', $tenant->id)->sole()->id)->toBe($first->id)
        ->and(Statement::query()->count())->toBe(1)
        ->and($subscription->refresh()->renews_on->toDateString())->toBe('2027-01-01')
        ->and($again->drafted)->toBe(0)->and($again->alreadyDrafted)->toBe(1);
});

it('leaves alone a month that was already issued', function (): void {
    [$tenant] = statementCompany();
    $statement = resolve(App\Modules\Billing\Actions\GenerateStatement::class)->handle($tenant->id, statementMonth(), App\Models\User::factory()->create());
    $statement->forceFill(['status' => StatementStatus::Issued, 'issued_at' => now(), 'issued_by' => $statement->created_by])->save();

    resolve(RenewSubscriptions::class)->handle();

    expect(Statement::query()->count())->toBe(1)->and($statement->refresh()->status)->toBe(StatementStatus::Issued);
});

it('takes the month from the calendar of Mexico City, not from UTC', function (): void {
    $this->travelTo('2026-12-01 03:00:00'); // still the evening of 30 November there
    [$tenant] = statementCompany(['starts_on' => '2026-10-01', 'renews_on' => '2026-11-01']);
    App\Modules\Billing\Models\AccountCompany::query()->update(['starts_on' => '2026-10-01']);

    resolve(RenewSubscriptions::class)->handle();

    expect(Statement::query()->where('tenant_id', $tenant->id)->sole()->period_start->toDateString())->toBe('2026-11-01');
});

it('does not bill a trial, an ended plan, or a plan that has not started', function (SubscriptionStatus $status, string $startsOn): void {
    [$tenant] = statementCompany(['status' => $status, 'starts_on' => $startsOn, 'renews_on' => '2027-02-01']);

    $summary = resolve(RenewSubscriptions::class)->handle();

    expect(Statement::query()->where('tenant_id', $tenant->id)->count())->toBe(0)->and($summary->skipped)->toBe([]);
})->with([
    'trial' => [SubscriptionStatus::Trial, '2026-11-01'],
    'ended' => [SubscriptionStatus::Ended, '2026-11-01'],
    'starts next month' => [SubscriptionStatus::Active, '2027-01-01'],
]);

it('still bills a company with a balance past due', function (): void {
    [$tenant] = statementCompany(['status' => SubscriptionStatus::PastDue]);

    resolve(RenewSubscriptions::class)->handle();

    expect(Statement::query()->where('tenant_id', $tenant->id)->count())->toBe(1);
});

describe('a cancellation scheduled for the cut', function (): void {
    it('ends the plan at the cut, with no statement for the month it no longer covers, and says so in the log and the audit', function (): void {
        Log::spy();
        [$tenant, $subscription] = statementCompany(['status' => SubscriptionStatus::CancelScheduled, 'renews_on' => '2026-12-01']);

        $summary = resolve(RenewSubscriptions::class)->handle();

        expect($subscription->refresh()->status)->toBe(SubscriptionStatus::Ended)
            ->and(Statement::query()->count())->toBe(0)
            ->and($summary->ended)->toBe(1)
            ->and(AuditEntry::query()->where('event', 'billing.subscription_ended')->where('subject_id', $subscription->id)->count())->toBe(1);
        Log::shouldHaveReceived('info')->with('billing.subscription_ended', ['tenant_id' => $tenant->id, 'period' => '2026-12'])->once();
    });

    it('ends it once: the second run finds it ended', function (): void {
        statementCompany(['status' => SubscriptionStatus::CancelScheduled, 'renews_on' => '2026-12-01']);
        resolve(RenewSubscriptions::class)->handle();

        $again = resolve(RenewSubscriptions::class)->handle();

        expect($again->ended)->toBe(0)->and(AuditEntry::query()->where('event', 'billing.subscription_ended')->count())->toBe(1);
    });

    it('keeps billing a cancellation whose cut has not come', function (): void {
        [$tenant, $subscription] = statementCompany(['status' => SubscriptionStatus::CancelScheduled, 'renews_on' => '2027-01-01']);

        $summary = resolve(RenewSubscriptions::class)->handle();

        expect($subscription->refresh()->status)->toBe(SubscriptionStatus::CancelScheduled)
            ->and(Statement::query()->where('tenant_id', $tenant->id)->count())->toBe(1)
            ->and($summary->ended)->toBe(0);
    });
});

it('skips the company that cannot be drafted, says why, and goes on with the rest', function (): void {
    Log::spy();
    [$needsQuote] = statementCompany(['seats' => 150]);
    [$fine] = statementCompany();
    $unlinked = Tenant::factory()->create();
    Subscription::factory()->create(['tenant_id' => $unlinked->id, 'starts_on' => '2026-11-01', 'renews_on' => '2026-12-01']);

    $summary = resolve(RenewSubscriptions::class)->handle();

    expect(Statement::query()->pluck('tenant_id')->all())->toBe([$fine->id])
        ->and(array_column($summary->skipped, 'tenant_id'))->toEqualCanonicalizing([$needsQuote->id, $unlinked->id])
        ->and($summary->drafted)->toBe(1);
    Log::shouldHaveReceived('warning')->with('billing.renewal_skipped', Mockery::on(fn (array $context): bool => $context['tenant_id'] === $unlinked->id && is_string($context['reason'])))->once();
});

it('totals what it drafted by paying account, so a consultant is reviewed once', function (): void {
    [, $account] = paidCompany('consultant');
    $a = planFor($account);
    $b = planFor($account);
    [$other] = statementCompany();

    $summary = resolve(RenewSubscriptions::class)->handle();

    $row = collect($summary->byAccount)->firstWhere('account_id', $account->id);
    expect($summary->byAccount)->toHaveCount(2)
        ->and($row['drafts'])->toBe(2)
        ->and($row['total_cents'])->toBe((int) Statement::query()->whereIn('tenant_id', [$a->id, $b->id])->sum('total_cents'))
        ->and($other->id)->not->toBe($a->id);
});

it('writes one line of log for the run, with counts', function (): void {
    Log::spy();
    statementCompany();

    resolve(RenewSubscriptions::class)->handle();

    Log::shouldHaveReceived('info')->with('billing.renewal_run', ['period' => '2026-12', 'drafted' => 1, 'already_drafted' => 0, 'ended' => 0, 'skipped' => 0])->once();
});

it('drafts, on any day after it, the prorated first month of a plan that starts mid-month', function (): void {
    $this->travelTo('2026-12-11 10:00:00');
    [$tenant] = statementCompany(['starts_on' => '2026-12-10', 'renews_on' => '2027-01-01']);

    $summary = resolve(RenewSubscriptions::class)->handle();

    $statement = Statement::query()->where('tenant_id', $tenant->id)->sole();
    expect($statement->period_start->toDateString())->toBe('2026-12-01')
        ->and($statement->snapshot['proration'])->toEqual(['days_remaining' => 22, 'period_days' => 31])
        ->and($summary->drafted)->toBe(1);
});

describe('the access of a company up to date (D2)', function (): void {
    it('keeps a company that owes nothing past due active to the 4th of the next month, midnight in Mexico City', function (): void {
        $this->travelTo('2026-12-31 08:00:00'); // 2:00 on 31 December there
        [$tenant] = statementCompany();
        $tenant->update(['active_until' => '2026-12-01 06:00:00']);
        // Issued this month and not paid yet: not past due, so the company keeps going.
        Statement::factory()->issued()->create(['tenant_id' => $tenant->id, 'period_start' => '2026-12-01', 'period_end' => '2027-01-01', 'issued_at' => '2026-12-20 10:00:00']);

        resolve(RenewSubscriptions::class)->handle();

        expect($tenant->refresh()->active_until?->toIso8601String())->toBe('2027-01-04T06:00:00+00:00');

        $this->travelTo('2027-01-01 08:00:00');
        resolve(RenewSubscriptions::class)->handle();

        expect($tenant->refresh()->active_until?->toIso8601String())->toBe('2027-02-04T06:00:00+00:00');
    });

    it('never finds a company up to date blocked in the first hours of the month, before the renewal of that night', function (string $moment): void {
        $this->travelTo('2026-12-31 08:00:00'); // 2:00 on 31 December there: the last run of the month
        [$tenant] = statementCompany();
        $tenant->update(['active_until' => '2026-12-01 06:00:00']);
        resolve(RenewSubscriptions::class)->handle();

        $this->travelTo(Carbon\CarbonImmutable::parse($moment, 'America/Mexico_City'));

        expect($tenant->refresh()->status())->toBe(TenantStatus::Active)
            ->and($tenant->status()->isBlocked())->toBeFalse();
    })->with(['2027-01-01 00:00', '2027-01-01 01:00', '2027-01-01 01:59', '2027-01-03 23:59']);

    it('gives no days beyond the cut to a plan that ends at it, and the usual ones to a cancellation further away', function (string $renewsOn, string $until): void {
        [$tenant] = statementCompany(['status' => SubscriptionStatus::CancelScheduled, 'renews_on' => $renewsOn]);
        $tenant->update(['active_until' => '2026-12-01 06:00:00']);

        resolve(RenewSubscriptions::class)->handle();

        expect($tenant->refresh()->active_until?->toIso8601String())->toBe($until);
    })->with([
        'ends at the next cut' => ['2027-01-01', '2027-01-01T06:00:00+00:00'],
        'ends at a later cut' => ['2027-02-01', '2027-01-04T06:00:00+00:00'],
    ]);

    it('lets the access run out for a company with a statement past due, a plan that ended, a trial, or one that starts later', function (array $plan, bool $overdue): void {
        [$tenant] = statementCompany($plan);
        $tenant->update(['active_until' => '2026-12-10 06:00:00']);

        if ($overdue) {
            Statement::factory()->issued()->create(['tenant_id' => $tenant->id, 'period_start' => '2026-10-01', 'period_end' => '2026-11-01', 'issued_at' => '2026-10-01 10:00:00']);
        }

        resolve(RenewSubscriptions::class)->handle();

        expect($tenant->refresh()->active_until?->toIso8601String())->toBe('2026-12-10T06:00:00+00:00');
    })->with([
        'past due' => [[], true],
        'marked past due' => [['status' => SubscriptionStatus::PastDue], false],
        'ended at this cut' => [['status' => SubscriptionStatus::CancelScheduled, 'renews_on' => '2026-12-01'], false],
        'ended' => [['status' => SubscriptionStatus::Ended], false],
        'trial' => [['status' => SubscriptionStatus::Trial], false],
        'starts next month' => [['starts_on' => '2027-01-01', 'renews_on' => '2027-02-01'], false],
    ]);

    it('never shortens a date set by hand nor lifts a suspension', function (): void {
        [$tenant] = statementCompany();
        $tenant->update(['active_until' => '2027-12-31 06:00:00']);
        [$suspended] = statementCompany();
        $suspended->update(['active_until' => '2026-11-15 06:00:00', 'restriction' => App\Modules\Tenancy\Enums\TenantRestriction::Suspended, 'restriction_reason' => 'Fraude', 'restricted_at' => now()]);

        resolve(RenewSubscriptions::class)->handle();

        expect($tenant->refresh()->active_until?->toIso8601String())->toBe('2027-12-31T06:00:00+00:00')
            ->and($suspended->refresh()->restriction)->toBe(App\Modules\Tenancy\Enums\TenantRestriction::Suspended);
    });
});

it('runs from the billing:renew command', function (): void {
    [$tenant] = statementCompany();

    $this->artisan('billing:renew')->expectsOutputToContain('Borradores: 1')->assertSuccessful();

    expect(Statement::query()->where('tenant_id', $tenant->id)->count())->toBe(1);
});

it('shows a draft the cut made as made by the monthly renewal, not by a person', function (): void {
    [$tenant] = statementCompany();
    resolve(RenewSubscriptions::class)->handle();

    $described = resolve(App\Modules\Billing\Actions\DescribeStatement::class)->handle(Statement::query()->where('tenant_id', $tenant->id)->sole());

    expect($described['statement']['created_by'])->toBe('Renovación mensual');
});
