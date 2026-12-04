<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Support\ScheduleDrift;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Inertia\Testing\AssertableInertia;

mutates(ScheduleDrift::class);

/*
 * «Desfasados» (board Horarios): whoever worked, on average over the last 4 whole weeks, more than 30 minutes a day away
 * from their agreed schedule. Only the days their schedule set as working days and they marked complete are measured; at
 * least 5 of them. And how many people with a schedule each weekday expects.
 */

beforeEach(function (): void {
    // Wednesday 25 November 2026, 12:00 in Mexico City: the last 4 whole weeks run from Monday 26 October to Sunday 22 November.
    $this->travelTo(CarbonImmutable::parse('2026-11-25 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** A person with Monday to Friday of 8 h (Saturday 4 h with `$saturday`), since always. */
function scheduled(string $name, bool $saturday = false): Employee
{
    $person = EmployeeFactory::new()->create(['tenant_id' => test()->tenant->id, 'work_center_id' => test()->plant->id, 'name' => $name]);
    AttendanceSchedule::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id,
        'minutes_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => $saturday ? 240 : 0, 7 => 0]]);

    return $person;
}

/** A day worked from 08:00 for `$minutes`, local. */
function workedDay(Employee $person, string $date, int $minutes, bool $withEnd = true): void
{
    $start = CarbonImmutable::parse("{$date} 08:00", 'America/Mexico_City');
    AttendanceMark::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => MarkType::Start, 'marked_at' => $start->utc()]);

    if ($withEnd) {
        AttendanceMark::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => MarkType::End, 'marked_at' => $start->addMinutes($minutes)->utc()]);
    }
}

/** The first `$count` weekdays of the last 4 whole weeks, Monday 26 October on. */
function driftWeekdays(int $count = 20): array
{
    $days = [];

    for ($day = CarbonImmutable::parse('2026-10-26'); count($days) < $count; $day = $day->addDay()) {
        if (! $day->isWeekend()) {
            $days[] = $day->toDateString();
        }
    }

    return $days;
}

function driftOf(Employee ...$people): array
{
    return resolve(ScheduleDrift::class)->of(array_map(fn (Employee $person): string => $person->id, $people));
}

describe('who drifted', function (): void {
    it('averages what each person worked against their schedule on the working days they marked complete', function (): void {
        $bruno = scheduled('Bruno Salas');
        foreach (driftWeekdays() as $date) {
            workedDay($bruno, $date, 550);
        }

        expect(driftOf($bruno))->toBe([$bruno->id => ['days' => 20, 'planned' => 480, 'worked' => 550, 'difference' => 70]]);
    });

    it('takes a person who works less than agreed too', function (): void {
        $lucia = scheduled('Lucía Fernández');
        foreach (driftWeekdays(6) as $date) {
            workedDay($lucia, $date, 435);
        }

        expect(driftOf($lucia))->toBe([$lucia->id => ['days' => 6, 'planned' => 480, 'worked' => 435, 'difference' => -45]]);
    });

    it('leaves out whoever is 30 minutes away or less, and takes whoever is 31', function (int $minutes, bool $drifted): void {
        $ana = scheduled('Ana López');
        foreach (driftWeekdays(5) as $date) {
            workedDay($ana, $date, $minutes);
        }

        expect(array_key_exists($ana->id, driftOf($ana)))->toBe($drifted);
    })->with([
        '30 more' => [510, false],
        '31 more' => [511, true],
        '30 less' => [450, false],
        '31 less' => [449, true],
    ]);

    it('needs 5 days measured', function (int $days, bool $drifted): void {
        $ana = scheduled('Ana López');
        foreach (driftWeekdays($days) as $date) {
            workedDay($ana, $date, 600);
        }

        expect(array_key_exists($ana->id, driftOf($ana)))->toBe($drifted);
    })->with(['4 days' => [4, false], '5 days' => [5, true]]);

    it('does not measure a day off, a rest day, a day with no end, this week nor a week before the 4', function (): void {
        $ana = scheduled('Ana López');
        foreach (driftWeekdays(5) as $date) {
            workedDay($ana, $date, 480);
        }
        // A Saturday of rest, a day with no end, two of this week and one of the week before the 4: all of them long.
        workedDay($ana, '2026-10-31', 600);
        workedDay($ana, '2026-11-02', 600, withEnd: false);
        workedDay($ana, '2026-11-23', 700);
        workedDay($ana, '2026-11-24', 700);
        workedDay($ana, '2026-10-23', 700);

        expect(driftOf($ana))->toBe([]);
    });

    it('measures a Saturday of the schedule against its own hours', function (): void {
        $ana = scheduled('Ana López', saturday: true);
        foreach (['2026-10-31', '2026-11-07', '2026-11-14', '2026-11-21', '2026-10-26'] as $date) {
            workedDay($ana, $date, CarbonImmutable::parse($date)->isSaturday() ? 300 : 540);
        }

        expect(driftOf($ana))->toBe([$ana->id => ['days' => 5, 'planned' => 288, 'worked' => 348, 'difference' => 60]]);
    });

    it('leaves out whoever has no schedule: 8 h a day is not an agreement', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        foreach (driftWeekdays() as $date) {
            workedDay($bob, $date, 600);
        }

        expect(driftOf($bob))->toBe([]);
    });
});

describe('the page of schedules', function (): void {
    it('counts the people drifted on their own tab and lists them, 25 at a time, with their averages', function (): void {
        $bruno = scheduled('Bruno Salas');
        $lucia = scheduled('Lucía Fernández');
        scheduled('Ana López');
        foreach (driftWeekdays(10) as $date) {
            workedDay($bruno, $date, 550);
            workedDay($lucia, $date, 435);
        }
        $this->actingAs($this->hr);

        $this->get(route('tenant.attendance.schedules.index', ['acme', 'status' => 'drifted']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.status', 'drifted')
                ->where('counts.drifted', 2)
                ->where('people.total', 2)
                ->where('people.per_page', 25)
                ->where('people.data.0.name', 'Bruno Salas')
                ->where('people.data.0.drift', ['days' => 10, 'planned' => 480, 'worked' => 550, 'difference' => 70])
                ->where('people.data.1.drift.difference', -45));
    });

    it('lists nobody on «Desfasados» while nobody drifted', function (): void {
        scheduled('Ana López');
        EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $this->actingAs($this->hr);

        $this->get(route('tenant.attendance.schedules.index', ['acme', 'status' => 'drifted']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts.drifted', 0)->where('people.total', 0)->where('people.data', []));
    });

    it('says how many people with a schedule each weekday expects, Monday first', function (): void {
        scheduled('Ana López');
        scheduled('Bruno Salas', saturday: true);
        EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $this->actingAs($this->hr);

        $this->get(route('tenant.attendance.schedules.index', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('coverage', [2, 2, 2, 2, 2, 1, 0]));
    });
});
