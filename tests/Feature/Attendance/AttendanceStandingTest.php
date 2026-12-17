<?php

declare(strict_types=1);

use App\Modules\Attendance\Contracts\AttendanceStanding;
use App\Modules\Attendance\Data\AttendanceSetup;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\OvertimeStatus;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePersonCenter;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\OvertimeDay;
use App\Modules\Attendance\Support\CompanyAttendanceStanding;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;

mutates(CompanyAttendanceStanding::class);

beforeEach(function (): void {
    $this->a = Tenant::factory()->create();
    $this->b = Tenant::factory()->create();
    $this->standing = resolve(AttendanceStanding::class);
});

it('tells a company that has not started: no policy, nobody to schedule, nothing to correct', function (): void {
    workIn($this->a);

    expect($this->standing->current())->toEqual(new AttendanceSetup(false, 0, 0));
});

it('counts the people of the centers in use without a schedule and the corrections waiting for RH, never of another company', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->a->id]);
    $center = WorkCenter::factory()->for($this->a)->create();
    $people = Employee::factory()->count(3)->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id]);
    AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $people[0]->id]);
    // Someone who left, and someone of an archived center: neither is waited for.
    Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id]);
    Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => WorkCenter::factory()->for($this->a)->create(['archived_at' => now()])->id]);
    CorrectionRequest::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $people[1]->id]);
    CorrectionRequest::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $people[1]->id, 'status' => CorrectionStatus::Rejected, 'resolved_by' => App\Models\User::factory()->create()->id, 'resolved_at' => now(), 'note' => 'Ya estaba bien.']);
    Employee::factory()->count(2)->create(['tenant_id' => $this->b->id]);
    CorrectionRequest::factory()->count(2)->create(['tenant_id' => $this->b->id]);
    workIn($this->a);

    // Its center has no zone yet (M7: Humi knows it too), and none of the three has a CURP (Disposiciones, Cuarta III).
    expect($this->standing->current())->toEqual(new AttendanceSetup(true, 2, 1, centersWithoutZones: 1, withoutCurp: 3));
});

it('counts a person with several schedules once, and one whose first schedule has not started yet as without one', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->a->id]);
    $center = WorkCenter::factory()->for($this->a)->create();
    [$many, $later, $none] = Employee::factory()->count(3)->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id])->all();
    AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $many->id]);
    AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $many->id, 'valid_from' => now()->subDays(5)->toDateString()]);
    AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $many->id, 'valid_from' => now()->addDays(5)->toDateString()]);
    AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $later->id, 'valid_from' => now()->addDays(5)->toDateString()]);
    workIn($this->a);

    expect($this->standing->current()->unscheduled)->toBe(2)->and($none->id)->not->toBe($later->id);
});

it('counts the weeks disputed and waiting for RH, of anyone and any week, never of another company', function (): void {
    App\Modules\Attendance\Models\WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $this->a->id, 'week_start' => '2026-11-02']);
    App\Modules\Attendance\Models\WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $this->a->id, 'week_start' => '2026-10-26']);
    App\Modules\Attendance\Models\WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $this->a->id]);
    App\Modules\Attendance\Models\WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $this->b->id]);
    workIn($this->a);

    expect($this->standing->current()->disputedWeeks)->toBe(2);
});

it('counts the marks made without a connection that need RH, with flags or from over 7 days ago, never of another company', function (): void {
    Tests\Support\OfflineDeliveries::accepted(offlinePerson($this->a), '2026-11-02 09:00', flags: [App\Modules\Attendance\Enums\ReviewFlag::NoPosition]);
    Tests\Support\OfflineDeliveries::accepted(offlinePerson($this->a), '2026-11-02 09:01', receivedAt: CarbonImmutable::now()->subDays(8));
    Tests\Support\OfflineDeliveries::accepted(offlinePerson($this->a), '2026-11-02 09:02', receivedAt: CarbonImmutable::now()->subDays(6));
    Tests\Support\OfflineDeliveries::accepted(offlinePerson($this->b), '2026-11-02 09:00', flags: [App\Modules\Attendance\Enums\ReviewFlag::NoPosition]);
    workIn($this->a);

    expect($this->standing->current()->offlineNeedsReview)->toBe(2);
});

it('tells Humi today in each center\'s zone and this week\'s overtime against the year\'s cap, in counts, never of another company', function (): void {
    // Tuesday 1 December 2026 at 12:00 in Mexico City; the week of 30 November.
    $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'America/Mexico_City'));
    $center = WorkCenter::factory()->for($this->a)->create(['timezone' => 'America/Mexico_City']);
    $starts = [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => null, 7 => null];
    [$waited, $late, $tired, $busy] = Employee::factory()->count(4)->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id])->all();
    foreach ([$waited, $late] as $person) {
        AttendanceSchedule::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id, 'starts_by_weekday' => $starts]);
    }
    $mark = fn (Employee $person, MarkType $type, string $local) => AttendanceMark::factory()->create([
        'tenant_id' => $this->a->id, 'employee_id' => $person->id, 'work_center_id' => $center->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
    ]);
    $mark($late, MarkType::Start, '2026-12-01 08:40');
    // Yesterday's day of `$tired` never ended; `$busy` worked 15 h on Monday: 7 h of overtime, near the 9 h of 2026 (80 % is 7 h 12 min).
    $mark($tired, MarkType::Start, '2026-11-30 07:00');
    $mark($busy, MarkType::Start, '2026-11-30 06:00');
    $mark($busy, MarkType::End, '2026-11-30 21:15');
    $stranger = Employee::factory()->create(['tenant_id' => $this->b->id, 'work_center_id' => WorkCenter::factory()->for($this->b)->create()->id]);
    AttendanceSchedule::factory()->create(['tenant_id' => $this->b->id, 'employee_id' => $stranger->id, 'starts_by_weekday' => $starts]);
    workIn($this->a);

    expect($this->standing->current())->toMatchObject([
        'notArrivedToday' => 1, 'lateToday' => 1, 'openYesterday' => 1, 'nearOvertimeCap' => 1, 'overOvertimeCap' => 0,
    ]);
});

it('tells Humi how many people went past the internal cap of their base center this week, a count, never of another company (criterio 2.3)', function (): void {
    // Tuesday 1 December 2026 at 12:00 in Mexico City; the week of 30 November.
    $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'America/Mexico_City'));
    AttendancePolicy::factory()->create(['tenant_id' => $this->a->id, 'centers_may_override' => true, 'internal_overtime_cap_hours' => 2]);
    $plant = WorkCenter::factory()->for($this->a)->create(['timezone' => 'America/Mexico_City']);
    $office = WorkCenter::factory()->for($this->a)->create(['timezone' => 'America/Mexico_City']);
    // The office has no cap of its own over the company's 2 h.
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $office->id, 'mode' => CenterMode::Company, 'internal_overtime_cap_hours' => 0]);
    $worked = function (Tenant $tenant, WorkCenter $center, string $end): void {
        $person = Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id]);
        foreach ([[MarkType::Start, '2026-11-30 08:00'], [MarkType::End, $end]] as [$type, $local]) {
            AttendanceMark::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $person->id, 'work_center_id' => $center->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc()]);
        }
    };
    // At the plant: 2 h of overtime, the cap exactly, and 2 h 01 min, past it. At the office: 5 h, with no cap.
    $worked($this->a, $plant, '2026-11-30 18:00');
    $worked($this->a, $plant, '2026-11-30 18:01');
    $worked($this->a, $office, '2026-11-30 21:00');
    AttendancePolicy::factory()->create(['tenant_id' => $this->b->id, 'internal_overtime_cap_hours' => 1]);
    $worked($this->b, WorkCenter::factory()->for($this->b)->create(), '2026-11-30 21:00');
    workIn($this->a);

    expect($this->standing->current()->overInternalCap)->toBe(1);
});

it('tells Humi how many people work far from their schedule, as «Desfasados» counts them, never of another company', function (): void {
    // Wednesday 25 November 2026: the last 4 whole weeks run from Monday 26 October to Sunday 22 November.
    $this->travelTo(CarbonImmutable::parse('2026-11-25 12:00', 'America/Mexico_City'));
    $workDays = function (Tenant $tenant, int $minutes): void {
        $person = Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::factory()->for($tenant)->create()->id]);
        AttendanceSchedule::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $person->id]);
        foreach (['2026-11-16', '2026-11-17', '2026-11-18', '2026-11-19', '2026-11-20'] as $date) {
            $start = CarbonImmutable::parse("{$date} 08:00", 'America/Mexico_City');
            AttendanceMark::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => MarkType::Start, 'marked_at' => $start->utc()]);
            AttendanceMark::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => MarkType::End, 'marked_at' => $start->addMinutes($minutes)->utc()]);
        }
    };
    $workDays($this->a, 540);
    $workDays($this->a, 420);
    $workDays($this->a, 490);
    $workDays($this->b, 600);
    workIn($this->a);

    expect($this->standing->current()->driftedSchedules)->toBe(2);
});

it('counts the centers in use where nobody can mark by zone: neither an archived one, one in the field, one with a zone, nor another company\'s', function (): void {
    [$bare, $alsoBare, $zoned, $field] = WorkCenter::factory()->for($this->a)->count(4)->create()->all();
    WorkCenter::factory()->for($this->a)->create(['archived_at' => now()]);
    AttendanceZone::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $zoned->id]);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $field->id]);
    WorkCenter::factory()->for($this->b)->create();
    workIn($this->a);

    expect($this->standing->current()->centersWithoutZones)->toBe(2)->and($bare->id)->not->toBe($alsoBare->id);
});

describe('the week that last ended', function (): void {
    beforeEach(function (): void {
        // Wednesday 11 November 2026 in Mexico City: the last week that ended is the one of Monday 2 November.
        $this->travelTo(CarbonImmutable::parse('2026-11-11 12:00', 'America/Mexico_City'));
        $this->center = WorkCenter::factory()->for($this->a)->create();
        $this->person = fn (): Employee => Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id]);
    });

    it('counts the active people whose week waits for their answer, never one who left, of another week or company', function (): void {
        $week = fn (Employee $person, string $start = '2026-11-02') => App\Modules\Attendance\Models\WeeklyConfirmation::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id, 'week_start' => $start]);
        $week(($this->person)());
        $week(($this->person)());
        App\Modules\Attendance\Models\WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $this->a->id, 'employee_id' => ($this->person)()->id, 'week_start' => '2026-11-02']);
        App\Modules\Attendance\Models\WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $this->a->id, 'employee_id' => ($this->person)()->id, 'week_start' => '2026-11-02']);
        $week(($this->person)(), '2026-10-26');
        $week(($this->person)(), '2026-11-09');
        $week(Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id]));
        App\Modules\Attendance\Models\WeeklyConfirmation::factory()->create(['tenant_id' => $this->b->id, 'week_start' => '2026-11-02']);
        workIn($this->a);

        expect($this->standing->current()->unconfirmedWeeks)->toBe(2);
    });

    it('counts the people whose week broke a limit of arts. 66 or 68, not one only near it, nor of another week', function (): void {
        $day = function (Employee $person, string $start, string $end): void {
            foreach ([[MarkType::Start, $start], [MarkType::End, $end]] as [$type, $local]) {
                AttendanceMark::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id, 'work_center_id' => $this->center->id,
                    'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc()]);
            }
        };
        // 13 h on Tuesday: over 12 h in a day (art. 68). 10 h: 2 h of overtime, within every limit. 13 h this week: not ended.
        $day(($this->person)(), '2026-11-03 07:00', '2026-11-03 20:00');
        $day(($this->person)(), '2026-11-03 08:00', '2026-11-03 18:00');
        $day(($this->person)(), '2026-11-10 07:00', '2026-11-10 20:00');
        workIn($this->a);

        expect($this->standing->current()->overLimits)->toBe(1);
    });
});

function offlinePerson(Tenant $tenant): Employee
{
    workIn($tenant);

    return Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::factory()->for($tenant)->create()->id]);
}

it('counts the centers in use whose own rules apply: the company lets them, not in the field, not archived (criterio 4.1, v0.13)', function (): void {
    $plant = WorkCenter::factory()->for($this->a)->create();
    $office = WorkCenter::factory()->for($this->a)->create();
    $field = WorkCenter::factory()->for($this->a)->create();
    $closed = WorkCenter::factory()->for($this->a)->create(['archived_at' => now()]);
    foreach ([$plant, $office, $field, $closed] as $center) {
        AttendanceZone::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id]);
    }
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id, 'mode' => CenterMode::Company, 'require_qr_onsite' => false]);
    // Nothing of its own, in the field, archived: none counts.
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $office->id, 'mode' => CenterMode::Company]);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $field->id, 'mode' => CenterMode::Field, 'require_qr_onsite' => false]);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $closed->id, 'mode' => CenterMode::Company, 'require_qr_onsite' => false]);
    AttendancePolicy::factory()->create(['tenant_id' => $this->a->id, 'centers_may_override' => false]);
    workIn($this->a);

    expect($this->standing->current()->centersWithOwnRules)->toBe(0);

    AttendancePolicy::query()->update(['centers_may_override' => true]);

    expect($this->standing->current()->centersWithOwnRules)->toBe(1);
});

it('counts the active people who may also mark in another center, never by an archived one nor their own, nor of another company (criterio 4.2)', function (): void {
    $plant = WorkCenter::factory()->for($this->a)->create();
    $office = WorkCenter::factory()->for($this->a)->create();
    $closed = WorkCenter::factory()->for($this->a)->create(['archived_at' => now()]);
    $enable = fn (Employee $person, WorkCenter $center) => AttendancePersonCenter::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $center->id]);
    [$ana, $bob, $eva] = Employee::factory()->count(3)->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id])->all();
    $enable($ana, $office);
    $enable($ana, $closed);
    $enable($bob, $closed);
    $enable(Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id]), $office);
    $stranger = Employee::factory()->create(['tenant_id' => $this->b->id, 'work_center_id' => WorkCenter::factory()->for($this->b)->create()->id]);
    $enable($stranger, WorkCenter::factory()->for($this->b)->create());
    workIn($this->a);

    expect($this->standing->current()->peopleInMoreCenters)->toBe(1);

    $enable($eva, $office);

    expect($this->standing->current()->peopleInMoreCenters)->toBe(2);
});

it('counts the active people with a badge in use and this week\'s marks at the center\'s tablet, never whose, nor of another company (criterio 4.2)', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $plant = WorkCenter::factory()->for($this->a)->create();
    $kiosk = App\Modules\Attendance\Models\KioskDevice::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id]);
    [$ana, $bob, $eva] = Employee::factory()->count(3)->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id])->all();
    $badge = App\Modules\WorkerAccess\Models\WorkerBadge::factory()->withPin()->create(['tenant_id' => $this->a->id, 'employee_id' => $ana->id]);
    App\Modules\WorkerAccess\Models\WorkerBadge::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $bob->id]);
    App\Modules\WorkerAccess\Models\WorkerBadge::factory()->revoked()->create(['tenant_id' => $this->a->id, 'employee_id' => $eva->id]);
    $gone = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id]);
    App\Modules\WorkerAccess\Models\WorkerBadge::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $gone->id]);
    $stranger = Employee::factory()->create(['tenant_id' => $this->b->id, 'work_center_id' => WorkCenter::factory()->for($this->b)->create()->id]);
    App\Modules\WorkerAccess\Models\WorkerBadge::factory()->create(['tenant_id' => $this->b->id, 'employee_id' => $stranger->id]);
    $tablet = fn (string $local) => AttendanceMark::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $ana->id, 'work_center_id' => $plant->id, 'type' => MarkType::Start,
        'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'method' => App\Modules\Attendance\Enums\MarkMethod::KioskBadge, 'badge_id' => $badge->id, 'kiosk_id' => $kiosk->id]);
    // Monday 9 and Tuesday 10 November are this week; Friday 6, the one before.
    $tablet('2026-11-06 08:00');
    $tablet('2026-11-09 08:00');
    $tablet('2026-11-10 08:00');
    AttendanceMark::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $bob->id, 'work_center_id' => $plant->id, 'marked_at' => now()]);
    workIn($this->a);

    expect($this->standing->current())->peopleWithBadge->toBe(2)->tabletMarksThisWeek->toBe(2);
});

it('counts this week\'s returns to work after a day closed with its end, at the tablet too, never whose nor of another company (criterio 5.2)', function (): void {
    // Wednesday 11 November 2026: Monday 9 is this week, Friday 6 the one before.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $plant = WorkCenter::factory()->for($this->a)->create();
    [$ana, $bob] = Employee::factory()->count(2)->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id])->all();
    $mark = fn (Employee $person, MarkType $type, string $local, array $with = []) => AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => $type,
        'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), ...$with,
    ]);
    $returning = function (Employee $person, string $date, array $with = []) use ($mark): void {
        $mark($person, MarkType::Start, "{$date} 08:00");
        $mark($person, MarkType::End, "{$date} 16:00");
        $mark($person, MarkType::Start, "{$date} 19:00", ['return_reason' => 'Volví a cerrar el inventario.', ...$with]);
        $mark($person, MarkType::End, "{$date} 21:00");
    };
    $returning($ana, '2026-11-06');
    $returning($ana, '2026-11-09');
    $returning($bob, '2026-11-10', ['return_reason' => null, 'method' => App\Modules\Attendance\Enums\MarkMethod::OfflineDeclared]);
    $mark($bob, MarkType::Start, '2026-11-11 08:00');
    $stranger = Employee::factory()->create(['tenant_id' => $this->b->id, 'work_center_id' => WorkCenter::factory()->for($this->b)->create()->id]);
    $returning($stranger, '2026-11-09');
    workIn($this->a);

    expect($this->standing->current()->returnsThisWeek)->toBe(2);
});

it('tells Humi how many days with overtime wait for RH, only of whoever\'s base center asks it, never of another company (criterio 2.10)', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->a->id, 'centers_may_override' => true]);
    $plant = WorkCenter::factory()->for($this->a)->create();
    $office = WorkCenter::factory()->for($this->a)->create();
    // Only the plant asks it.
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id, 'mode' => CenterMode::Company, 'overtime_requires_authorization' => true]);
    $atPlant = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id]);
    $atOffice = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $office->id]);
    OvertimeDay::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $atPlant->id, 'date' => '2026-11-02']);
    OvertimeDay::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $atPlant->id, 'date' => '2026-11-03']);
    OvertimeDay::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $atPlant->id, 'date' => '2026-11-04', 'status' => OvertimeStatus::Authorized]);
    OvertimeDay::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $atOffice->id]);
    AttendancePolicy::factory()->create(['tenant_id' => $this->b->id, 'overtime_requires_authorization' => true]);
    OvertimeDay::factory()->create(['tenant_id' => $this->b->id]);
    workIn($this->a);

    expect($this->standing->current()->overtimeToAuthorize)->toBe(2);

    // Nobody asks it any more: the days left behind wait for nobody.
    AttendanceCenterMode::query()->where('work_center_id', $plant->id)->update(['overtime_requires_authorization' => false]);

    expect($this->standing->current()->overtimeToAuthorize)->toBe(0);
});

it('counts the active people of the centers in use without a CURP, which the record for the authority asks (Cuarta III), never of another company', function (): void {
    $plant = WorkCenter::factory()->for($this->a)->create();
    [$ana, $bob] = Employee::factory()->count(2)->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id])->all();
    Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id]);
    Employee::factory()->create(['tenant_id' => $this->b->id, 'work_center_id' => WorkCenter::factory()->for($this->b)->create()->id]);
    workIn($this->a);
    resolve(IdentityDocuments::class)->record($ana->id, new IdentityDocumentsData('HEGG560427MVZRRL04', null, null));

    expect($this->standing->current())
        ->withoutCurp->toBe(1)
        ->curpDue->toBeNull()
        ->curpDaysLeft->toBeNull();
});

it('dates the CURP by the size of the company (Transitorio Segundo), with the days left in its time zone, and no date up to ten people', function (int $people, string $now, ?string $due, ?int $daysLeft): void {
    $this->travelTo(CarbonImmutable::parse($now, 'UTC'));
    $plant = WorkCenter::factory()->for($this->a)->create();
    Employee::factory()->count($people)->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id]);
    workIn($this->a);

    expect($this->standing->current())
        ->curpDue->toBe($due)
        ->curpDaysLeft->toBe($daysLeft);
})->with([
    'ten people: no date' => [10, '2029-12-30 18:00:00', null, null],
    'eleven people, the evening before in Mexico City' => [11, '2030-01-01 05:00:00', '2030-01-01', 1],
    'eleven people, the day itself' => [11, '2030-01-01 07:00:00', '2030-01-01', 0],
    'eleven people, after it' => [11, '2030-02-01 18:00:00', '2030-01-01', 0],
]);
