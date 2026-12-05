<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\OvertimeStatus;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Support\LegalLimits;
use App\Modules\Attendance\Support\OvertimeStates;
use App\Modules\Attendance\Support\OvertimeWeeks;
use App\Modules\Attendance\Support\PersonWeek;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\OvertimeDecisionFactory;
use Database\Factories\Organization\EmployeeFactory;

/*
 * The days with overtime of criterio 2.10: counted live as 2.9 counts them (OvertimeWeeks), kept in a table that follows
 * the marks (SyncOvertimeDays), with RH's decisions applied only while their minutes are the day's (OvertimeStates).
 */
mutates(OvertimeWeeks::class, OvertimeStates::class);

beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City: the week of 2 November is over, the one of the 9th is not.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Mexico_City']);
    $this->ana = overtimePerson($this->plant);
});

/** A person of the center with the factory's schedule: eight hours Monday to Friday, weekends off. */
function overtimePerson(WorkCenter $center): Employee
{
    $person = EmployeeFactory::new()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id]);
    AttendanceSchedule::factory()->create(['tenant_id' => $center->tenant_id, 'employee_id' => $person->id]);

    return $person;
}

/** A mark of `$person` at a local time of Mexico City. */
function overtimeMark(Employee $person, MarkType $type, string $local): AttendanceMark
{
    return AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id,
        'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
    ]);
}

/**
 * A day from `$start` to `$end` (local times of `$date`), with no break.
 *
 * @return array{AttendanceMark, AttendanceMark}
 */
function overtimeDay(Employee $person, string $date, string $start, string $end): array
{
    return [overtimeMark($person, MarkType::Start, "{$date} {$start}"), overtimeMark($person, MarkType::End, "{$date} {$end}")];
}

/** Minutes of the week of 2 November 2026 by date, of `$person`. */
function overtimeOf(Employee $person): array
{
    return OvertimeWeeks::of([$person->id], CarbonImmutable::parse('2026-11-02'), CarbonImmutable::parse('2026-11-08'))[$person->id];
}

it('counts the hour past an eight-hour schedule as the day\'s overtime', function (): void {
    overtimeDay($this->ana, '2026-11-02', '09:00', '18:00');

    expect(overtimeOf($this->ana))->toBe(['2026-11-02' => 60]);
});

it('leaves out a day with no end and a rest day worked, which has no overtime to decide', function (): void {
    overtimeMark($this->ana, MarkType::Start, '2026-11-03 09:00');
    overtimeMark($this->ana, MarkType::BreakStart, '2026-11-03 19:00');
    // Saturday is a rest day: its ten hours go apart (criterio 2.9).
    overtimeDay($this->ana, '2026-11-07', '08:00', '18:00');

    expect(overtimeOf($this->ana))->toBe([]);
});

it('leaves out the day still open now, whose stretches may still grow', function (): void {
    overtimeDay($this->ana, '2026-11-10', '08:00', '19:00');

    expect(OvertimeWeeks::of([$this->ana->id], CarbonImmutable::parse('2026-11-10'), CarbonImmutable::parse('2026-11-10'))[$this->ana->id])->toBe([]);

    // The next day's start makes it the last no more: it is closed.
    overtimeMark($this->ana, MarkType::Start, '2026-11-11 08:00');

    expect(OvertimeWeeks::of([$this->ana->id], CarbonImmutable::parse('2026-11-10'), CarbonImmutable::parse('2026-11-10'))[$this->ana->id])->toBe(['2026-11-10' => 180]);
});

it('counts the minutes of an open day toward the weekly maximum, as the week of the person does', function (): void {
    $max = LegalLimits::weeklyOrdinaryMinutes(2026);
    // Ten hours Monday to Friday: the weekly maximum is crossed on Friday (criterio 2.9).
    AttendanceSchedule::query()->where('employee_id', $this->ana->id)->update(['minutes_by_weekday' => [1 => 600, 2 => 600, 3 => 600, 4 => 600, 5 => 600, 6 => 0, 7 => 0]]);
    overtimeDay($this->ana, '2026-11-02', '08:00', '18:00');
    overtimeDay($this->ana, '2026-11-03', '08:00', '18:00');
    // Wednesday's end was forgotten: its stretch up to the break counts, the day has no overtime to decide.
    overtimeMark($this->ana, MarkType::Start, '2026-11-04 08:00');
    overtimeMark($this->ana, MarkType::BreakStart, '2026-11-04 18:00');
    overtimeDay($this->ana, '2026-11-05', '08:00', '18:00');
    overtimeDay($this->ana, '2026-11-06', '08:00', '18:00');
    $week = PersonWeek::view($this->ana->id, 'Ana', WeekPeriod::ofDate(CarbonImmutable::parse('2026-11-02'), 'America/Mexico_City'));
    $live = array_column($week['days'], 'overtimeMinutes', 'date');

    expect(overtimeOf($this->ana))->toBe(['2026-11-06' => 3000 - $max])
        ->and($live['2026-11-06'])->toBe(3000 - $max);
});

it('reads several people over several weeks, each by their own marks', function (): void {
    $luis = overtimePerson($this->plant);
    overtimeDay($this->ana, '2026-10-26', '09:00', '18:30');
    overtimeDay($luis, '2026-11-04', '09:00', '19:00');

    expect(OvertimeWeeks::of([$this->ana->id, $luis->id], CarbonImmutable::parse('2026-10-28'), CarbonImmutable::parse('2026-11-02')))->toBe([
        $this->ana->id => ['2026-10-26' => 90],
        $luis->id => ['2026-11-04' => 120],
    ]);
});

it('reads in a fixed number of queries, for one person or thirty', function (int $people): void {
    $everyone = [$this->ana, ...array_map(fn (): Employee => overtimePerson($this->plant), array_fill(0, $people - 1, null))];
    foreach ($everyone as $person) {
        overtimeDay($person, '2026-11-02', '09:00', '18:00');
    }
    $ids = array_map(fn (Employee $person): string => $person->id, $everyone);

    $this->expectsDatabaseQueryCount(7);

    expect(OvertimeWeeks::of($ids, CarbonImmutable::parse('2026-10-19'), CarbonImmutable::parse('2026-11-11')))->toHaveCount($people);
})->with([1, 30]);

/** RH decided the day `$date` of `$person` at `$minutes`. */
function overtimeDecided(Employee $person, string $date, int $minutes, bool $authorized = true, string $reason = 'Cierre de inventario del mes.'): void
{
    $factory = OvertimeDecisionFactory::new()->state(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'date' => $date, 'minutes' => $minutes, 'reason' => $reason]);
    ($authorized ? $factory : $factory->notAuthorized())->createOne();
}

it('leaves pending a day RH has not decided', function (): void {
    expect(OvertimeStates::of([$this->ana->id => ['2026-11-02' => 60]]))->toBe([
        $this->ana->id => ['2026-11-02' => ['status' => OvertimeStatus::Pending, 'reason' => null, 'minutes' => 60]],
    ]);
});

it('applies the last decision of a day while its minutes are the day\'s', function (): void {
    overtimeDecided($this->ana, '2026-11-02', 60, false, 'No se pidió quedarse.');
    overtimeDecided($this->ana, '2026-11-02', 60, true, 'Sí se pidió: cierre de mes.');
    overtimeDecided($this->ana, '2026-11-03', 60);

    expect(OvertimeStates::of([$this->ana->id => ['2026-11-02' => 60, '2026-11-03' => 90]]))->toBe([
        $this->ana->id => [
            '2026-11-02' => ['status' => OvertimeStatus::Authorized, 'reason' => 'Sí se pidió: cierre de mes.', 'minutes' => 60],
            // Decided at an hour; it is an hour and a half now: back to pending.
            '2026-11-03' => ['status' => OvertimeStatus::Pending, 'reason' => null, 'minutes' => 90],
        ],
    ]);
});

it('applies again the last decision of the minutes the day came back to', function (): void {
    overtimeDecided($this->ana, '2026-11-02', 60, true, 'Cierre de mes.');
    overtimeDecided($this->ana, '2026-11-02', 90, false, 'La media hora de más no se pidió.');

    expect(OvertimeStates::of([$this->ana->id => ['2026-11-02' => 60]])[$this->ana->id]['2026-11-02'])
        ->toBe(['status' => OvertimeStatus::Authorized, 'reason' => 'Cierre de mes.', 'minutes' => 60]);
});

it('orders two decisions of the same second by their sequence, never by their time or id', function (): void {
    $this->freezeTime();
    overtimeDecided($this->ana, '2026-11-02', 60, false, 'Primero: no.');
    overtimeDecided($this->ana, '2026-11-02', 60, true, 'Después: sí.');

    expect(OvertimeStates::of([$this->ana->id => ['2026-11-02' => 60]])[$this->ana->id]['2026-11-02']['reason'])->toBe('Después: sí.');
});

it('reads the decisions in one query, and none with no days', function (): void {
    $luis = overtimePerson($this->plant);
    overtimeDecided($luis, '2026-11-04', 120);

    $this->expectsDatabaseQueryCount(1);

    expect(OvertimeStates::of([]))->toBe([])
        ->and(OvertimeStates::of([$this->ana->id => [], $luis->id => ['2026-11-04' => 120]])[$luis->id]['2026-11-04']['status'])->toBe(OvertimeStatus::Authorized);
});
