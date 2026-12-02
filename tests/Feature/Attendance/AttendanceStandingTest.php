<?php

declare(strict_types=1);

use App\Modules\Attendance\Contracts\AttendanceStanding;
use App\Modules\Attendance\Data\AttendanceSetup;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Support\CompanyAttendanceStanding;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;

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

    // Its center has no zone yet (M7: Humi knows it too).
    expect($this->standing->current())->toEqual(new AttendanceSetup(true, 2, 1, centersWithoutZones: 1));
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
    Tests\Support\OfflineDeliveries::accepted(offlinePerson($this->a), '2026-11-02 09:01', receivedAt: Carbon\CarbonImmutable::now()->subDays(8));
    Tests\Support\OfflineDeliveries::accepted(offlinePerson($this->a), '2026-11-02 09:02', receivedAt: Carbon\CarbonImmutable::now()->subDays(6));
    Tests\Support\OfflineDeliveries::accepted(offlinePerson($this->b), '2026-11-02 09:00', flags: [App\Modules\Attendance\Enums\ReviewFlag::NoPosition]);
    workIn($this->a);

    expect($this->standing->current()->offlineNeedsReview)->toBe(2);
});

it('counts the centers in use where nobody can mark by zone: neither an archived one, one in the field, one with a zone, nor another company\'s', function (): void {
    [$bare, $alsoBare, $zoned, $field] = WorkCenter::factory()->for($this->a)->count(4)->create()->all();
    WorkCenter::factory()->for($this->a)->create(['archived_at' => now()]);
    App\Modules\Attendance\Models\AttendanceZone::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $zoned->id]);
    App\Modules\Attendance\Models\AttendanceCenterMode::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $field->id]);
    WorkCenter::factory()->for($this->b)->create();
    workIn($this->a);

    expect($this->standing->current()->centersWithoutZones)->toBe(2)->and($bare->id)->not->toBe($alsoBare->id);
});

describe('the week that last ended', function (): void {
    beforeEach(function (): void {
        // Wednesday 11 November 2026 in Mexico City: the last week that ended is the one of Monday 2 November.
        $this->travelTo(Carbon\CarbonImmutable::parse('2026-11-11 12:00', 'America/Mexico_City'));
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
            foreach ([[App\Modules\Attendance\Enums\MarkType::Start, $start], [App\Modules\Attendance\Enums\MarkType::End, $end]] as [$type, $local]) {
                App\Modules\Attendance\Models\AttendanceMark::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $person->id, 'work_center_id' => $this->center->id,
                    'type' => $type, 'marked_at' => Carbon\CarbonImmutable::parse($local, 'America/Mexico_City')->utc()]);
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
