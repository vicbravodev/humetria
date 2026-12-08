<?php

declare(strict_types=1);

use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Support\PunchWorkerDay;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;

mutates(PunchWorkerDay::class);

/* The day of a person says the clock of their center and what was agreed for today in it (contract §4). */
beforeEach(function (): void {
    // 01:00 of Saturday the 5th in Mexico City, 23:00 of Friday the 4th in Tijuana.
    $this->travelTo(CarbonImmutable::parse('2026-12-05 07:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Tijuana']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
});

/** @param  array<string, mixed>  $state */
function agreedSchedule(array $state = []): void
{
    AttendanceSchedule::factory()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, ...$state]);
}

function dayOfAna(): ?App\Modules\WorkerAccess\Data\WorkerDay
{
    return resolve(PunchWorkerDay::class)->of(new WorkerIdentity(test()->tenant->id, test()->ana->id, 'Acme', test()->ana->name));
}

it('says the zone of the center and the schedule agreed for today there, with its start', function (): void {
    agreedSchedule(['starts_by_weekday' => [1 => null, 2 => null, 3 => null, 4 => null, 5 => 485, 6 => null, 7 => null]]);

    expect(dayOfAna()?->timezone)->toBe('America/Tijuana')
        ->and(dayOfAna()?->schedule)->toBe(['start' => '08:05', 'minutes' => 480]);
});

it('says the minutes alone where RH set no start time', function (?array $starts): void {
    agreedSchedule(['starts_by_weekday' => $starts]);

    expect(dayOfAna()?->schedule)->toBe(['start' => null, 'minutes' => 480]);
})->with(['no start times' => [null], 'none for today' => [[5 => null]]]);

it('says midnight as a start time, not as no start time', function (): void {
    agreedSchedule(['starts_by_weekday' => [5 => 0]]);

    expect(dayOfAna()?->schedule)->toBe(['start' => '00:00', 'minutes' => 480]);
});

it('says no schedule on a rest day', function (): void {
    $this->plant->update(['timezone' => 'America/Mexico_City']);
    agreedSchedule();

    expect(dayOfAna()?->timezone)->toBe('America/Mexico_City')->and(dayOfAna()?->schedule)->toBeNull();
});

it('says no schedule for a weekday it does not name, before it starts, or with none at all', function (?array $state): void {
    if ($state !== null) {
        agreedSchedule($state);
    }

    expect(dayOfAna()?->schedule)->toBeNull();
})->with([
    'the weekday is not named' => [['minutes_by_weekday' => [1 => 480]]],
    'starts tomorrow' => [['valid_from' => '2026-12-05']],
    'none' => [null],
]);

it('reads the schedule in effect today, not an earlier one', function (): void {
    agreedSchedule();
    agreedSchedule(['valid_from' => '2026-12-04', 'minutes_by_weekday' => [5 => 360]]);

    expect(dayOfAna()?->schedule)->toBe(['start' => null, 'minutes' => 360]);
});
