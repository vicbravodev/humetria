<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Support\PanelScope;
use App\Modules\Attendance\Support\TodayAtWork;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;

mutates(TodayAtWork::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    LeaveSetting::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Mexico_City']);
});

/** «Hoy» of the company at a local time of Mexico City (a Tuesday unless said otherwise). */
function todayAt(string $local): array
{
    test()->travelTo(CarbonImmutable::parse($local, 'America/Mexico_City'));

    return resolve(TodayAtWork::class)->of(PanelScope::of(resolve(WorkCenters::class), resolve(Roster::class), null)->byCenter);
}

/**
 * Someone of `$center` who works Monday to Friday from `$start` (minutes from midnight; null: no start time), 8 h.
 *
 * @param  array<string, mixed>  $schedule
 */
function todayPerson(WorkCenter $center, ?int $start = 480, array $schedule = [], ?EmployeeFactory $employee = null): Employee
{
    $person = ($employee ?? EmployeeFactory::new())->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id]);
    AttendanceSchedule::factory()->create([
        'tenant_id' => $center->tenant_id, 'employee_id' => $person->id,
        'starts_by_weekday' => $start === null ? null : [1 => $start, 2 => $start, 3 => $start, 4 => $start, 5 => $start, 6 => null, 7 => null],
        ...$schedule,
    ]);

    return $person;
}

/** A mark of `$person` at a local time of their center. */
function todayMark(Employee $person, MarkType $type, string $local): void
{
    $zone = WorkCenter::query()->findOrFail($person->work_center_id)->timezone;
    AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id,
        'type' => $type, 'marked_at' => CarbonImmutable::parse($local, $zone)->utc(), 'timezone' => $zone,
    ]);
}

it('counts nobody before the start time and its tolerance have passed, with the tolerance exact included', function (): void {
    todayPerson($this->plant);

    expect(todayAt('2026-12-01 07:59')['notArrived'])->toBe(0)
        ->and(todayAt('2026-12-01 08:10')['notArrived'])->toBe(0)
        ->and(todayAt('2026-12-01 08:11')['notArrived'])->toBe(1)
        ->and(todayAt('2026-12-01 08:11')['expected'])->toBe(1);
});

it('reads the company\'s tolerance', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'late_tolerance_minutes' => 0]);
    todayPerson($this->plant);

    expect(todayAt('2026-12-01 08:01'))->toMatchArray(['notArrived' => 1, 'tolerance' => 0]);
});

it('holds each person to the tolerance of their base center, and says one only when the centers in view share it (criterio 4.1)', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'late_tolerance_minutes' => 10, 'centers_may_override' => true]);
    $office = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Mexico_City']);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'late_tolerance_minutes' => 20]);
    // At 08:15: the plant's person is within its 20 minutes, the office's is past the company's 10.
    todayPerson($this->plant);
    todayMark(todayPerson($this->plant), MarkType::Start, '2026-12-01 08:15');
    todayPerson($office);
    todayMark(todayPerson($office), MarkType::Start, '2026-12-01 08:12');

    expect(todayAt('2026-12-01 08:15'))->toMatchArray(['notArrived' => 1, 'late' => 1, 'tolerance' => null]);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id, 'mode' => CenterMode::Company, 'late_tolerance_minutes' => 20]);
    expect(todayAt('2026-12-01 08:15'))->toMatchArray(['notArrived' => 0, 'late' => 0, 'tolerance' => 20]);
});

it('counts who arrived, and among them who started past the tolerance', function (): void {
    todayMark(todayPerson($this->plant), MarkType::Start, '2026-12-01 07:58');
    todayMark(todayPerson($this->plant), MarkType::Start, '2026-12-01 08:25');
    todayPerson($this->plant);

    expect(todayAt('2026-12-01 09:00'))->toBe([
        'expected' => 3, 'arrived' => 2, 'notArrived' => 1, 'late' => 1, 'withoutStart' => 0, 'openYesterday' => 0, 'tolerance' => 10,
    ]);
});

it('never waits for someone resting, away with vacations or a leave, who left, or of another company; and counts apart who has no start time', function (): void {
    todayPerson($this->plant, 480, ['minutes_by_weekday' => [1 => 480, 2 => 0, 3 => 480, 4 => 480, 5 => 480, 6 => 480, 7 => 0]]);
    $away = todayPerson($this->plant);
    LeaveRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $away->id, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-01', 'working_days' => 1]);
    todayPerson($this->plant, 480, [], EmployeeFactory::new()->deactivated());
    todayPerson($this->plant, null);
    // No schedule at all: 8 h a day and Sunday to rest (criterio 2.9), with no start time to wait for.
    EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $other = Tenant::factory()->create();
    todayPerson(WorkCenter::factory()->for($other)->create());

    expect(todayAt('2026-12-01 12:00'))->toMatchArray(['expected' => 0, 'notArrived' => 0, 'withoutStart' => 2])
        // On Sunday nobody without a schedule works.
        ->and(todayAt('2026-12-06 12:00')['withoutStart'])->toBe(0);
});

it('reads each center\'s today in its own zone', function (): void {
    $tijuana = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Tijuana']);
    todayPerson($this->plant, 600);
    todayPerson($tijuana, 600);

    // 10:30 in Mexico City is 08:30 in Tijuana: only the plant's is late.
    expect(todayAt('2026-12-01 10:30')['notArrived'])->toBe(1)
        // Midnight passed in Mexico City (Wednesday 00:30, the plant waits for 10:00), not in Tijuana (Tuesday 22:30, past 10:00).
        ->and(todayAt('2026-12-02 00:30'))->toMatchArray(['expected' => 2, 'notArrived' => 1]);
});

it('waits for a night shift from its start, and keeps it open after midnight without calling it forgotten until 16 hours', function (): void {
    $night = todayPerson($this->plant, 1320, ['shift_type' => ShiftType::Night]);
    todayMark($night, MarkType::Start, '2026-11-30 22:00');
    todayMark($night, MarkType::End, '2026-12-01 05:00');

    expect(todayAt('2026-12-01 21:00'))->toMatchArray(['notArrived' => 0, 'arrived' => 0, 'expected' => 1, 'openYesterday' => 0])
        ->and(todayAt('2026-12-01 22:11'))->toMatchArray(['notArrived' => 1]);

    todayMark($night, MarkType::Start, '2026-12-01 22:05');

    expect(todayAt('2026-12-01 23:00'))->toMatchArray(['notArrived' => 0, 'arrived' => 1, 'late' => 0])
        // Wednesday 03:00: Tuesday's night is still going.
        ->and(todayAt('2026-12-02 03:00'))->toMatchArray(['openYesterday' => 0, 'notArrived' => 0])
        // Wednesday 14:05, 16 hours after it started: its end was forgotten.
        ->and(todayAt('2026-12-02 14:05'))->toMatchArray(['openYesterday' => 1]);
});

it('counts yesterday\'s days with no end: forgotten 16 hours on, or followed by today\'s start', function (): void {
    todayMark(todayPerson($this->plant), MarkType::Start, '2026-11-30 08:00');
    todayMark($again = todayPerson($this->plant), MarkType::Start, '2026-11-30 14:00');
    $closed = todayPerson($this->plant);
    todayMark($closed, MarkType::Start, '2026-11-30 08:00');
    todayMark($closed, MarkType::End, '2026-11-30 17:00');

    // Tuesday 05:00: Monday's 08:00 is 21 hours open; the one of 14:00, 15.
    expect(todayAt('2026-12-01 05:00')['openYesterday'])->toBe(1);

    todayMark($again, MarkType::Start, '2026-12-01 07:55');

    expect(todayAt('2026-12-01 08:00')['openYesterday'])->toBe(2);
});

it('reads «Hoy» in the same queries however many people and centers', function (int $people): void {
    $tijuana = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Tijuana']);
    foreach (range(1, $people) as $index) {
        todayMark(todayPerson($index % 2 === 0 ? $this->plant : $tijuana), MarkType::Start, '2026-11-30 08:00');
    }
    $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'America/Mexico_City'));
    $byCenter = PanelScope::of(resolve(WorkCenters::class), resolve(Roster::class), null)->byCenter;

    // The zones of the centers, the schedules, the windows and the marks, the absences and the policy.
    $this->expectsDatabaseQueryCount(6);
    resolve(TodayAtWork::class)->of($byCenter);
})->with(['2 people' => [2], '20 people' => [20]]);

it('reads the rules of the centers in one query more, however many people, when the company lets its centers change them', function (int $people): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true]);
    $tijuana = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Tijuana']);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $tijuana->id, 'mode' => CenterMode::Company, 'late_tolerance_minutes' => 20]);
    foreach (range(1, $people) as $index) {
        todayMark(todayPerson($index % 2 === 0 ? $this->plant : $tijuana), MarkType::Start, '2026-11-30 08:00');
    }
    $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'America/Mexico_City'));
    $byCenter = PanelScope::of(resolve(WorkCenters::class), resolve(Roster::class), null)->byCenter;

    $this->expectsDatabaseQueryCount(7);
    resolve(TodayAtWork::class)->of($byCenter);
})->with(['2 people' => [2], '20 people' => [20]]);

it('reads nothing for nobody', function (): void {
    $this->expectsDatabaseQueryCount(0);

    expect(resolve(TodayAtWork::class)->of([]))->toBe(['expected' => 0, 'arrived' => 0, 'notArrived' => 0, 'late' => 0, 'withoutStart' => 0, 'openYesterday' => 0, 'tolerance' => 0]);
});

describe('who marked today on a visit (criterio 4.2)', function (): void {
    /** The people of the company who marked on a visit today, at a local time of Mexico City. */
    function visitingAt(string $local): int
    {
        test()->travelTo(CarbonImmutable::parse($local, 'America/Mexico_City'));

        return resolve(TodayAtWork::class)->visiting(PanelScope::of(resolve(WorkCenters::class), resolve(Roster::class), null)->byCenter);
    }

    /** A mark of `$person` on a visit at `$center`, at a local time of their own center. */
    function visitMark(Employee $person, WorkCenter $center, string $local): void
    {
        $zone = WorkCenter::query()->findOrFail($person->work_center_id)->timezone;
        AttendanceMark::factory()->create([
            'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => MarkType::Start,
            'marked_at' => CarbonImmutable::parse($local, $zone)->utc(), 'timezone' => $zone, 'visit_center_id' => $center->id,
        ]);
    }

    it('counts each person once from midnight of their own center, never yesterday, nor whoever left', function (): void {
        $tijuana = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Tijuana']);
        $twice = todayPerson($this->plant);
        visitMark($twice, $tijuana, '2026-12-01 00:00');
        visitMark($twice, $tijuana, '2026-12-01 09:00');
        visitMark(todayPerson($this->plant), $tijuana, '2026-11-30 23:59');
        // Based in Tijuana: their today starts at Tijuana's midnight, two hours after Mexico City's.
        visitMark(todayPerson($tijuana), $this->plant, '2026-11-30 23:30');
        visitMark(todayPerson($tijuana), $this->plant, '2026-12-01 00:10');
        visitMark(todayPerson($this->plant, employee: EmployeeFactory::new()->deactivated()), $tijuana, '2026-12-01 09:00');

        expect(visitingAt('2026-12-01 12:00'))->toBe(2);
    });

    it('reads nothing for nobody', function (): void {
        $this->expectsDatabaseQueryCount(0);
        expect(resolve(TodayAtWork::class)->visiting([]))->toBe(0);
    });
});

describe('who came late on a visit (criterio 2.6, decisión del dueño 2026-12-02)', function (): void {
    /** A start of `$person` at a local time of Tijuana, on a visit there: the mark keeps their own center's zone. */
    function visitStartIn(Employee $person, WorkCenter $visited, string $local): void
    {
        AttendanceMark::factory()->create([
            'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => MarkType::Start,
            'marked_at' => CarbonImmutable::parse($local, $visited->timezone)->utc(), 'timezone' => 'America/Mexico_City', 'visit_center_id' => $visited->id,
        ]);
    }

    it('measures the start with the visited center\'s clock, and waits for whoever has not marked with their own', function (): void {
        $tijuana = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Tijuana']);
        // 08:00 of Tijuana is 10:00 in Mexico City: on time where they are.
        visitStartIn(todayPerson($this->plant), $tijuana, '2026-12-01 08:00');
        visitStartIn(todayPerson($this->plant), $tijuana, '2026-12-01 08:30');
        // Nobody knows where they will go: waited for by their own center's clock.
        todayPerson($this->plant);

        expect(todayAt('2026-12-01 10:40'))->toMatchArray(['expected' => 3, 'arrived' => 2, 'late' => 1, 'notArrived' => 1]);
    });

    it('reads «Hoy» in the same queries with visits to a center in view', function (): void {
        $tijuana = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Tijuana']);
        foreach (range(1, 5) as $index) {
            visitStartIn(todayPerson($this->plant), $tijuana, '2026-12-01 08:00');
        }
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'America/Mexico_City'));
        $byCenter = PanelScope::of(resolve(WorkCenters::class), resolve(Roster::class), null)->byCenter;

        $this->expectsDatabaseQueryCount(6);
        expect(resolve(TodayAtWork::class)->of($byCenter)['late'])->toBe(0);
    });
});
