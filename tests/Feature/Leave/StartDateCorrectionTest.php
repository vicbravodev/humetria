<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Leave\Actions\ConfirmStartDate;
use App\Modules\Leave\Actions\GrantEntitlements;
use App\Modules\Leave\Enums\EntryKind;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveEntry;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveStartDateReview;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Leave\Models\LeaveTermination;
use App\Modules\Leave\Support\Balances;
use App\Modules\Leave\Support\StartDateCorrection;
use App\Modules\Organization\Events\EmployeeStartDateChanged;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;

mutates(StartDateCorrection::class, ConfirmStartDate::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    LeaveSetting::factory()->create(['tenant_id' => $this->tenant->id, 'tracking_since' => '2025-01-01']);
    $this->rh = User::factory()->create();
    // Ana joined on 1 June 2020 and got her fifth year (20 days) on 1 June 2025.
    $this->travelTo('2025-06-01 18:00:00');
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'hired_on' => '2020-06-01']);
    resolve(GrantEntitlements::class)->handle();
});

/** @return list<array{int, string, int}> year, anniversary and days left of each period of Ana, oldest first */
function anasPeriods(): array
{
    $id = test()->ana->id;
    $years = LeaveEntitlement::query()->withoutGlobalScopes()->pluck('years_of_service', 'id');

    return array_map(fn ($period): array => [$years[$period->entitlementId], $period->anniversaryOn->toDateString(), $period->left()], Balances::of([$id])[$id] ?? []);
}

function correctAnasStart(string $hiredOn): void
{
    test()->ana->update(['hired_on' => $hiredOn]);
}

function confirmAnas(): LeaveStartDateReview
{
    workIn(test()->tenant);

    $review = LeaveStartDateReview::query()->where('employee_id', test()->ana->id)->sole();
    resolve(ConfirmStartDate::class)->handle($review->id, test()->rh->id);

    return $review->refresh();
}

it('never grants a second period on an anniversary that already has one when the hire date moves a whole year', function (): void {
    correctAnasStart('2019-06-01');
    $this->travelTo('2026-06-01 18:00:00');

    expect(resolve(GrantEntitlements::class)->handle())->toBe(1);

    workIn($this->tenant);
    expect(anasPeriods())->toBe([[5, '2025-06-01', 20], [7, '2026-06-01', 22]])
        ->and(LeaveStartDateReview::query()->sole()->only(['employee_id', 'confirmed_at']))->toBe(['employee_id' => $this->ana->id, 'confirmed_at' => null]);
});

it('asks RH to confirm as soon as the hire date is corrected, without waiting for the night job', function (): void {
    correctAnasStart('2019-06-01');

    event(new EmployeeStartDateChanged($this->tenant->id, $this->ana->id));

    workIn($this->tenant);
    expect(LeaveStartDateReview::query()->sole()->only(['employee_id', 'start_on', 'confirmed_at']))
        ->toMatchArray(['employee_id' => $this->ana->id, 'confirmed_at' => null])
        ->and(LeaveStartDateReview::query()->sole()->start_on->toDateString())->toBe('2019-06-01');
});

it('moves each period to the year its anniversary is under the confirmed date, with the days of that year, signed by who confirmed', function (): void {
    correctAnasStart('2019-06-01');
    resolve(GrantEntitlements::class)->handle();
    $statement = LeaveStatement::query()->withoutGlobalScopes()->sole();
    $statement->update(['acknowledged_at' => now()]);
    $this->travelTo('2025-06-03 18:00:00');

    $review = confirmAnas();
    workIn($this->tenant);

    $adjustment = LeaveEntry::query()->where('kind', EntryKind::Adjustment)->sole();
    expect(anasPeriods())->toBe([[6, '2025-06-01', 22]])
        ->and(LeaveEntitlement::query()->sole()->only(['statutory_days', 'extra_days']))->toBe(['statutory_days' => 22, 'extra_days' => 0])
        ->and($adjustment->only(['days', 'recorded_by', 'note']))->toBe(['days' => 2, 'recorded_by' => $this->rh->id, 'note' => 'Fecha de ingreso corregida: el periodo del año 5 pasa a ser del año 6.'])
        ->and($review->only(['confirmed_by']))->toBe(['confirmed_by' => $this->rh->id])
        ->and($review->confirmed_at?->toDateString())->toBe('2025-06-03')
        // The statement of the period is issued again with its new year, for the person to acknowledge it.
        ->and($statement->refresh()->acknowledged_at)->toBeNull()
        ->and($statement->issued_at->toDateString())->toBe('2025-06-03')
        ->and(AuditEntry::query()->where('event', 'leave.start_date_confirmed')->sole()->metadata)->toEqual(['employee_id' => $this->ana->id, 'periods' => 1, 'days' => 2]);
});

it('moves a period down a year, takes back the days over that year, and grants the anniversary now due', function (): void {
    correctAnasStart('2021-06-01');
    $this->travelTo('2026-06-01 18:00:00');

    expect(resolve(GrantEntitlements::class)->handle())->toBe(0);

    confirmAnas();

    expect(anasPeriods())->toBe([[4, '2025-06-01', 18], [5, '2026-06-01', 20]]);
});

it('raises nothing when the correction is of some days: each period keeps its year', function (): void {
    correctAnasStart('2020-05-25');
    $this->travelTo('2026-06-01 18:00:00');

    resolve(GrantEntitlements::class)->handle();

    workIn($this->tenant);
    expect(LeaveStartDateReview::query()->count())->toBe(0)
        ->and(anasPeriods())->toBe([[5, '2025-06-01', 20], [6, '2026-05-25', 22]]);
});

it('asks RH to look at a period it cannot place, and leaves it as it is when RH confirms', function (): void {
    // Moved half a year: the period of 1 June 2025 is no anniversary of 1 December 2019.
    correctAnasStart('2019-12-01');
    resolve(GrantEntitlements::class)->handle();

    workIn($this->tenant);
    expect(resolve(StartDateCorrection::class)->unplaced($this->ana->id))->toBe(['2025-06-01']);

    confirmAnas();

    expect(anasPeriods())->toBe([[5, '2025-06-01', 20]])
        ->and(LeaveEntry::query()->where('kind', EntryKind::Adjustment)->count())->toBe(0);
});

it('asks RH to look at a period the new date leaves before it, when no departure ended that relation', function (): void {
    correctAnasStart('2025-09-01');
    resolve(GrantEntitlements::class)->handle();

    workIn($this->tenant);
    expect(resolve(StartDateCorrection::class)->unplaced($this->ana->id))->toBe(['2025-06-01'])
        ->and(LeaveStartDateReview::query()->sole()->start_on->toDateString())->toBe('2025-09-01');
});

it('leaves alone the periods of a relation a settled departure ended', function (): void {
    LeaveTermination::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'terminated_on' => '2025-07-31', 'settled_at' => '2025-08-02 18:00:00', 'settled_by' => $this->rh->id]);
    $this->travelTo('2025-09-01 18:00:00');
    correctAnasStart('2025-09-01');

    resolve(GrantEntitlements::class)->handle();

    workIn($this->tenant);
    expect(LeaveStartDateReview::query()->count())->toBe(0);
});

it('places a period of a 29 February start on the 28th', function (): void {
    $this->travelTo('2025-02-28 18:00:00');
    $leap = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'hired_on' => '2020-02-29']);
    resolve(GrantEntitlements::class)->handle();
    $leap->update(['hired_on' => '2019-02-28']);
    resolve(GrantEntitlements::class)->handle();
    workIn($this->tenant);

    resolve(ConfirmStartDate::class)->handle(LeaveStartDateReview::query()->where('employee_id', $leap->id)->sole()->id, $this->rh->id);

    expect(LeaveEntitlement::query()->where('employee_id', $leap->id)->sole()->only(['years_of_service', 'statutory_days']))->toBe(['years_of_service' => 6, 'statutory_days' => 22]);
});

it('raises one review for a start date, and a new one only when the date changes again', function (): void {
    correctAnasStart('2019-06-01');
    resolve(GrantEntitlements::class)->handle();
    resolve(GrantEntitlements::class)->handle();
    confirmAnas();
    resolve(GrantEntitlements::class)->handle();

    expect(LeaveStartDateReview::query()->count())->toBe(1);

    correctAnasStart('2018-06-01');
    resolve(GrantEntitlements::class)->handle();

    expect(LeaveStartDateReview::query()->whereNull('confirmed_at')->sole()->start_on->toDateString())->toBe('2018-06-01');
});

it('confirms once: a second confirmation moves nothing', function (): void {
    correctAnasStart('2019-06-01');
    resolve(GrantEntitlements::class)->handle();
    confirmAnas();

    confirmAnas();

    expect(anasPeriods())->toBe([[6, '2025-06-01', 22]])
        ->and(LeaveEntry::query()->where('kind', EntryKind::Adjustment)->count())->toBe(1);
});

it('logs the review raised and the confirmation, with ids and counts', function (): void {
    correctAnasStart('2019-06-01');
    Log::spy();

    resolve(GrantEntitlements::class)->handle();
    confirmAnas();

    Log::shouldHaveReceived('info')->with('leave.start_date_review_raised', ['employee_id' => $this->ana->id])->once();
    Log::shouldHaveReceived('info')->with('leave.start_date_confirmed', ['employee_id' => $this->ana->id, 'periods' => 1, 'days' => 2])->once();
});

it('does not confirm the review of another company', function (): void {
    correctAnasStart('2019-06-01');
    resolve(GrantEntitlements::class)->handle();
    $review = LeaveStartDateReview::query()->withoutGlobalScopes()->sole();
    workIn(Tenant::factory()->create());

    expect(fn () => resolve(ConfirmStartDate::class)->handle($review->id, $this->rh->id))->toThrow(ModelNotFoundException::class)
        ->and($review->refresh()->confirmed_at)->toBeNull();
});
