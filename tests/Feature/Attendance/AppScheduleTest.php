<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\LunchRule;
use App\Modules\Attendance\Http\Controllers\AppScheduleController;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Support\AgreedDay;
use App\Modules\Attendance\Support\UpcomingDays;
use App\Modules\Leave\Models\LeaveHoliday;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftDeviceKey;

mutates(AppScheduleController::class, UpcomingDays::class, AgreedDay::class);

/*
 * The schedule of the next days from the app (contract docs/api/jornada.md §6): what the phone needs to remind the person to
 * mark, today and the six days after it at the clock of their center, with the instant each day starts and ends.
 */
beforeEach(function (): void {
    // Wednesday 9 December 2026, 09:00 in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2026-12-09 15:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    Tenant::factory()->create(['slug' => 'otra']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => (new SoftDeviceKey)->publicKey()]);
    $this->token = AppSessions::open($key)['token'];
});

/** Ana's schedule: eight hours Monday to Friday from 09:00, with the state given. @param  array<string, mixed>  $state */
function upcomingSchedule(array $state = []): AttendanceSchedule
{
    return AttendanceSchedule::factory()->create([
        'tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id,
        'starts_by_weekday' => [1 => 540, 2 => 540, 3 => 540, 4 => 540, 5 => 540, 6 => null, 7 => null],
        ...$state,
    ]);
}

function upcomingOfAna(string $slug = 'acme'): TestResponse
{
    return test()->getJson("/api/worker/v1/companies/{$slug}/schedule", ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token]);
}

/** @return array<string, mixed> */
function upcomingDay(string $date, ?string $startsAt, ?string $endsAt, ?string $start = '09:00', int $lunch = 0, ?int $counted = null, ?string $rule = null): array
{
    return ['date' => $date, 'off' => null, 'schedule' => [
        'start' => $start, 'minutes' => 480, 'lunchMinutes' => $lunch === 0 ? null : $lunch, 'lunchCountedMinutes' => $counted, 'lunchRule' => $rule,
        'startsAt' => $startsAt, 'endsAt' => $endsAt,
    ]];
}

it('gives today and the six days after it at the clock of the center, with the instant each day starts and ends', function (): void {
    upcomingSchedule();

    upcomingOfAna()->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson([
        'timezone' => 'America/Mexico_City',
        'days' => [
            upcomingDay('2026-12-09', '2026-12-09T15:00:00Z', '2026-12-09T23:00:00Z'),
            upcomingDay('2026-12-10', '2026-12-10T15:00:00Z', '2026-12-10T23:00:00Z'),
            upcomingDay('2026-12-11', '2026-12-11T15:00:00Z', '2026-12-11T23:00:00Z'),
            ['date' => '2026-12-12', 'off' => null, 'schedule' => null],
            ['date' => '2026-12-13', 'off' => null, 'schedule' => null],
            upcomingDay('2026-12-14', '2026-12-14T15:00:00Z', '2026-12-14T23:00:00Z'),
            upcomingDay('2026-12-15', '2026-12-15T15:00:00Z', '2026-12-15T23:00:00Z'),
        ],
    ]);
});

it('ends the day after the part of the lunch that is not worked', function (?LunchRule $rule, ?int $lunch, ?int $counted, string $endsAt): void {
    upcomingSchedule(['lunch_minutes' => $lunch, 'lunch_rule' => $rule]);

    expect(upcomingOfAna()->json('days.0'))->toBe(upcomingDay('2026-12-09', '2026-12-09T15:00:00Z', $endsAt, '09:00', $lunch ?? 0, $counted, $rule?->value));
})->with([
    'continuous: half an hour is worked' => [LunchRule::Continuous, 60, 30, '2026-12-09T23:30:00Z'],
    'on site: all of it is worked' => [LunchRule::OnSite, 60, 60, '2026-12-09T23:00:00Z'],
    'discontinuous: none of it is worked' => [LunchRule::Discontinuous, 90, 0, '2026-12-10T00:30:00Z'],
    'no lunch' => [null, null, null, '2026-12-09T23:00:00Z'],
]);

it('gives no instants for a day with no start time, and still its minutes', function (): void {
    upcomingSchedule(['starts_by_weekday' => [1 => 540, 2 => 540, 3 => null, 4 => 540, 5 => 540, 6 => null, 7 => null]]);

    expect(upcomingOfAna()->json('days.0'))->toBe(upcomingDay('2026-12-09', null, null, null));
});

it('reads each day with the schedule in effect that day', function (): void {
    upcomingSchedule();
    upcomingSchedule(['valid_from' => '2026-12-14', 'starts_by_weekday' => [1 => 420, 2 => 420, 3 => 420, 4 => 420, 5 => 420, 6 => null, 7 => null]]);

    $days = upcomingOfAna()->json('days');

    expect($days[4]['schedule'])->toBeNull()
        ->and($days[2]['schedule']['startsAt'])->toBe('2026-12-11T15:00:00Z')
        ->and($days[5]['schedule']['startsAt'])->toBe('2026-12-14T13:00:00Z')
        ->and($days[5]['schedule']['start'])->toBe('07:00');
});

it('gives every day with no schedule to a person who has none', function (): void {
    expect(upcomingOfAna()->json('days.*.schedule'))->toBe(array_fill(0, 7, null))
        ->and(upcomingOfAna()->json('days.*.date'))->toBe(['2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13', '2026-12-14', '2026-12-15']);
});

it('says a day off is a holiday, vacations or a leave, with no schedule, the holiday first', function (): void {
    upcomingSchedule();
    LeaveHoliday::factory()->create(['tenant_id' => $this->tenant->id, 'date' => '2026-12-10']);
    LeaveRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-11', 'working_days' => 2]);
    LeaveRequest::factory()->approved()->ofType(LeaveType::factory()->create(['tenant_id' => $this->tenant->id]))
        ->create(['employee_id' => $this->ana->id, 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-14', 'working_days' => 1]);
    LeaveRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'starts_on' => '2026-12-15', 'ends_on' => '2026-12-15', 'working_days' => 1]);

    $days = upcomingOfAna()->json('days');

    expect(array_map(fn (array $day): array => [$day['off'], $day['schedule'] === null], $days))->toBe([
        [null, false], ['holiday', true], ['vacation', true], [null, true], [null, true], ['leave', true], [null, false],
    ]);
});

it('gives only the holidays of the law in a company without Vacaciones y permisos: its own days live in that module', function (): void {
    // Monday 28 December 2026, 09:00 in Mexico City: the week crosses into 2027.
    $this->travelTo(CarbonImmutable::parse('2026-12-28 15:00:00', 'UTC'));
    $this->token = AppSessions::open(WorkerCredential::query()->where('employee_id', $this->ana->id)->sole())['token'];
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));
    upcomingSchedule();
    LeaveHoliday::factory()->create(['tenant_id' => $this->tenant->id, 'date' => '2026-12-31']);

    $response = upcomingOfAna();

    expect($response->json('days.3'))->toBe(upcomingDay('2026-12-31', '2026-12-31T15:00:00Z', '2026-12-31T23:00:00Z'))
        ->and($response->json('days.4'))->toBe(['date' => '2027-01-01', 'off' => 'holiday', 'schedule' => null]);
});

it('adds the holidays the company set to those of the law with Vacaciones y permisos, also across the year', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 15:00:00', 'UTC'));
    $this->token = AppSessions::open(WorkerCredential::query()->where('employee_id', $this->ana->id)->sole())['token'];
    upcomingSchedule();
    LeaveHoliday::factory()->create(['tenant_id' => $this->tenant->id, 'date' => '2026-12-31']);

    expect(upcomingOfAna()->json('days.*.off'))->toBe([null, null, null, 'holiday', 'holiday', null, null]);
});

it('gives no schedule before the person is hired', function (): void {
    upcomingSchedule();
    $this->ana->forceFill(['hired_on' => '2026-12-14'])->save();

    expect(array_map(fn (array $day): bool => $day['schedule'] !== null, upcomingOfAna()->json('days')))->toBe([false, false, false, false, false, true, true]);
});

it('counts the days and the instants at the clock of a center in another zone, across its change of hour', function (): void {
    // Friday 12 March 2027, 23:00 in Tijuana and already Saturday in Mexico City; Tijuana moves an hour forward on Sunday the 14th.
    $this->travelTo(CarbonImmutable::parse('2027-03-13 07:00:00', 'UTC'));
    $this->plant->update(['timezone' => 'America/Tijuana']);
    $this->token = AppSessions::open(WorkerCredential::query()->where('employee_id', $this->ana->id)->sole())['token'];
    upcomingSchedule();

    $response = upcomingOfAna();

    expect($response->json('timezone'))->toBe('America/Tijuana')
        ->and($response->json('days.0.date'))->toBe('2027-03-12')
        ->and($response->json('days.0.schedule.startsAt'))->toBe('2027-03-12T17:00:00Z')
        // Monday the 15th is the holiday of the third Monday of March (LFT art. 74).
        ->and($response->json('days.3.off'))->toBe('holiday')
        ->and($response->json('days.4.date'))->toBe('2027-03-16')
        ->and($response->json('days.4.schedule.startsAt'))->toBe('2027-03-16T16:00:00Z')
        ->and($response->json('days.4.schedule.endsAt'))->toBe('2027-03-17T00:00:00Z');
});

it('reads the week in a fixed number of queries', function (): void {
    upcomingSchedule();
    upcomingOfAna()->assertOk();

    $this->expectsDatabaseQueryCount(APP_SCHEDULE_QUERIES);

    upcomingOfAna()->assertOk();
});

const APP_SCHEDULE_QUERIES = 11;

it('reads nothing without a session, from another company, nor in a company without the registro de jornada', function (): void {
    $this->getJson('/api/worker/v1/companies/acme/schedule', ['X-App-Version' => '1.0.0'])->assertUnauthorized();
    upcomingOfAna('otra')->assertNotFound();

    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));

    upcomingOfAna()->assertNotFound();
});
