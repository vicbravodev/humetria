<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\ResolveDispute;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\ReviewFlag;
use App\Modules\Attendance\Http\Controllers\AttendanceController;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\AttendancePages;
use App\Modules\Attendance\Support\PanelScope;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\MarkReviewFactory;
use Database\Factories\Organization\EmployeeFactory;
use Inertia\Testing\AssertableInertia;
use Tests\Support\OfflineDeliveries;

mutates(AttendanceController::class, AttendancePages::class, PanelScope::class);

/** The queries of the overview, whatever the number of people, centers or marks (35: the page's schedules, for «Sin horario», the road to the first mark, and one for the absences of the page's people; one more: the zone of its week; one more: the marks made without a connection that need RH; three more: the people of the week, by their hire date
 * and the centers where they marked in it; six more: «Hoy», see TodayAtWork; one more: who marked on a visit today; one more: the company's policy, for the internal cap of each
 * person's base center, criterio 2.3; four more: in the road to the first mark, who has no CURP and a few of their names,
 * Disposiciones de la STPS, Cuarta III). */
const OVERVIEW_QUERIES = 51;

/** What the last closed week adds when the one shown is under way: its people, answers, marks and days away. */
const LAST_CLOSED_QUERIES = 10;

beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City: the last week that ended is 2 to 8 November.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->office = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas']);
    AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'latitude' => 19.432712, 'longitude' => -99.133298]);
    $this->ana = overviewPerson($this->plant, 'Ana López', 'Operadora');
    $this->bob = overviewPerson($this->plant, 'Bob Díaz', 'Almacenista');
    $this->carla = overviewPerson($this->office, 'Carla Ruiz', 'Analista');
    $this->dan = overviewPerson($this->office, 'Dan Soto', 'Contador');
    EmployeeFactory::new()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ex Empleado']);
    $closed = WorkCenter::factory()->for($this->tenant)->archived()->create();
    EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $closed->id, 'name' => 'Persona Archivada']);
    // Ana: Tuesday from 8 to 18, two hours of overtime; she confirmed. Bob disputed. Carla worked 13 h on Tuesday. Dan nothing.
    overviewDay($this->ana, '2026-11-03 08:00', '2026-11-03 18:00');
    WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02']);
    WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->bob->id, 'week_start' => '2026-11-02']);
    overviewDay($this->carla, '2026-11-03 07:00', '2026-11-03 20:00');
    WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->dan->id, 'week_start' => '2026-11-02']);
    CorrectionRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->dan->id]);
    // Only Dan has an agreed schedule.
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->dan->id]);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

function overviewPerson(WorkCenter $center, string $name, string $jobTitle): Employee
{
    return EmployeeFactory::new()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'name' => $name, 'job_title' => $jobTitle]);
}

/** A day of `$person` from a start to an end, local times of Mexico City, marked in a zone. */
function overviewDay(Employee $person, string $start, string $end): void
{
    foreach ([[MarkType::Start, $start], [MarkType::End, $end]] as [$type, $local]) {
        AttendanceMark::factory()->create([
            'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => $type,
            'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'latitude' => '19.432712', 'longitude' => '-99.133298', 'accuracy_m' => 12.5, 'distance_m' => 11.25,
        ]);
    }
}

/** The overview of the week of 2 to 8 November, the last one that ended, unless `$query` asks another. */
function overviewUrl(array $query = []): string
{
    return route('tenant.attendance.index', ['acme', 'week' => '2026-11-02', ...$query]);
}

describe('the summary', function (): void {
    it('opens on the week under way when none is asked, and keeps telling what the last closed one still lacks', function (): void {
        $this->actingAs($this->hr);

        $this->get(route('tenant.attendance.index', 'acme'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week', ['start' => '2026-11-09', 'end' => '2026-11-15', 'over' => false, 'previous' => '2026-11-02', 'next' => null])
            ->where('lastClosed', ['start' => '2026-11-02', 'end' => '2026-11-08', 'pending' => 2, 'disputed' => 1]));
        // The numbers are the ones of the tabs it leads to.
        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts.pending', 2)->where('counts.disputed', 1)
            ->where('lastClosed', null));
    });

    it('counts in the last closed week of one center only its people', function (): void {
        $this->actingAs($this->hr)->get(route('tenant.attendance.index', ['acme', 'center' => $this->plant->id]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('lastClosed', ['start' => '2026-11-02', 'end' => '2026-11-08', 'pending' => 0, 'disputed' => 1]));
    });

    it('shows RH a week that ended, by state, with the people page by page', function (): void {
        $this->actingAs($this->hr);

        $response = $this->get(overviewUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('attendance/index')
            ->where('week', ['start' => '2026-11-02', 'end' => '2026-11-08', 'over' => true, 'previous' => '2026-10-26', 'next' => '2026-11-09'])
            ->where('center', null)
            ->where('filters', ['q' => '', 'status' => 'all'])
            ->where('counts', ['all' => 4, 'pending' => 2, 'disputed' => 1, 'confirmed' => 1, 'away' => 0, 'at_risk' => 1])
            ->where('pendingCorrections', 1)
            ->where('centersWithoutZones', 1)
            ->where('canManage', true)
            ->where('people.total', 4)
            ->where('people.per_page', 25)
            ->where('people.data.0', [
                'id' => $this->ana->id, 'name' => 'Ana López', 'jobTitle' => 'Operadora', 'center' => 'Planta Norte',
                'ordinaryMinutes' => 480, 'overtimeMinutes' => 120, 'restDayMinutes' => 0, 'flags' => [], 'status' => 'confirmed', 'atRisk' => false, 'hasSchedule' => false, 'scheduleStartsOn' => null,
                'days' => [['worked' => 0, 'overtime' => 0], ['worked' => 600, 'overtime' => 120], ...array_fill(0, 5, ['worked' => 0, 'overtime' => 0])],
                'absentDays' => [], 'active' => true, 'dispute' => null, 'overInternalCap' => null,
            ])
            ->where('people.data.1.status', 'disputed')
            ->where('people.data.2', [
                'id' => $this->carla->id, 'name' => 'Carla Ruiz', 'jobTitle' => 'Analista', 'center' => 'Oficinas',
                'ordinaryMinutes' => 480, 'overtimeMinutes' => 300, 'restDayMinutes' => 0, 'flags' => ['day_over_12_hours', 'daily_overtime_over_4'], 'status' => 'pending', 'atRisk' => true, 'hasSchedule' => false, 'scheduleStartsOn' => null,
                'days' => [['worked' => 0, 'overtime' => 0], ['worked' => 780, 'overtime' => 300], ...array_fill(0, 5, ['worked' => 0, 'overtime' => 0])],
                'absentDays' => [], 'active' => true, 'dispute' => null, 'overInternalCap' => null,
            ])
            // Dan has no marks and a week still pending.
            ->where('people.data.3', [
                'id' => $this->dan->id, 'name' => 'Dan Soto', 'jobTitle' => 'Contador', 'center' => 'Oficinas',
                'ordinaryMinutes' => 0, 'overtimeMinutes' => 0, 'restDayMinutes' => 0, 'flags' => [], 'status' => 'pending', 'atRisk' => false, 'hasSchedule' => true, 'scheduleStartsOn' => null,
                'days' => array_fill(0, 7, ['worked' => 0, 'overtime' => 0]), 'absentDays' => [], 'active' => true, 'dispute' => null, 'overInternalCap' => null,
            ])
            ->where('hasCenters', true)
            // The centers have their own page: the overview sends none of them.
            ->missing('centers'));

        expect($response->getContent())->not->toContain('19.4327')->not->toContain('latitude')->not->toContain('longitude')
            ->not->toContain('accuracy')->not->toContain('distance')->not->toContain('credential_id')->not->toContain('credentialId');
    });

    it('gives each person the minutes of each day and of it the overtime, Monday to Sunday, for the week ribbon', function (): void {
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('people.data.0.days', [
                ['worked' => 0, 'overtime' => 0], ['worked' => 600, 'overtime' => 120], ['worked' => 0, 'overtime' => 0], ['worked' => 0, 'overtime' => 0],
                ['worked' => 0, 'overtime' => 0], ['worked' => 0, 'overtime' => 0], ['worked' => 0, 'overtime' => 0],
            ])
            ->where('people.data.2.days.1', ['worked' => 780, 'overtime' => 300])
            ->where('people.data.3.days', array_fill(0, 7, ['worked' => 0, 'overtime' => 0])));
    });

    it('adds up the hours of everyone in scope, not only of the page shown, and of one center when narrowed', function (): void {
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('hours', ['ordinaryMinutes' => 960, 'overtimeMinutes' => 420, 'restDayMinutes' => 0]));
        $this->get(overviewUrl(['center' => $this->office->id, 'q' => 'zzz']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('people.total', 0)
            ->where('hours', ['ordinaryMinutes' => 480, 'overtimeMinutes' => 300, 'restDayMinutes' => 0]));
    });

    it('counts apart the hours worked on a rest day, for the person and for everyone in scope', function (): void {
        // Dan and Ana work on Sunday the 8th, their rest day: Dan nothing else, Ana on top of her Tuesday.
        overviewDay($this->dan, '2026-11-08 08:00', '2026-11-08 16:00');
        overviewDay($this->ana, '2026-11-08 08:00', '2026-11-08 10:00');
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('people.data.0.restDayMinutes', 120)->where('people.data.0.ordinaryMinutes', 480)->where('people.data.0.overtimeMinutes', 120)
            ->where('people.data.3.restDayMinutes', 480)->where('people.data.3.ordinaryMinutes', 0)
            ->where('hours', ['ordinaryMinutes' => 960, 'overtimeMinutes' => 420, 'restDayMinutes' => 600]));
    });

    it('lists each state on its own tab, and the weeks at risk', function (string $status, array $names): void {
        $this->actingAs($this->hr);

        $this->get(overviewUrl(['status' => $status]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters.status', $status === 'everything' ? 'all' : $status)
            ->where('people.data', fn ($people): bool => collect($people)->pluck('name')->all() === $names));
    })->with([
        'pending, with no answer or a pending one' => ['pending', ['Carla Ruiz', 'Dan Soto']],
        'disputed' => ['disputed', ['Bob Díaz']],
        'confirmed' => ['confirmed', ['Ana López']],
        'at risk' => ['at_risk', ['Carla Ruiz']],
        'unknown, all of them' => ['everything', ['Ana López', 'Bob Díaz', 'Carla Ruiz', 'Dan Soto']],
    ]);

    it('tells apart who is near the year\'s weekly cap of overtime and who went over it, of everyone in scope', function (): void {
        // Ana: 7 h 30 min of overtime, 80 % of the 9 h of 2026 or more. Bob: 10 h, over them. Carla: 5 h, a day of 13 h, at risk for that alone.
        foreach (['04', '05'] as $day) {
            overviewDay($this->ana, "2026-11-{$day} 08:00", "2026-11-{$day} 18:00");
        }
        overviewDay($this->ana, '2026-11-06 08:00', '2026-11-06 17:30');
        foreach (['02', '03', '04', '05'] as $day) {
            overviewDay($this->bob, "2026-11-{$day} 07:00", "2026-11-{$day} 17:30");
        }
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('overtimeCap', ['near' => 1, 'over' => 1])
            ->where('counts.at_risk', 3));
        $this->get(overviewUrl(['center' => $this->office->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('overtimeCap', ['near' => 0, 'over' => 0]));
    });

    it('tells which weeks went past the company\'s internal cap and how many of everyone in scope, the exact cap not passed (criterio 2.3)', function (): void {
        // Ana: 2 h of overtime, the cap exactly. Carla: 5 h, past it.
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'internal_overtime_cap_hours' => 2]);
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('people.data.0.overInternalCap', null)
            ->where('people.data.1.overInternalCap', null)
            ->where('people.data.2.overInternalCap', 2)
            ->where('people.data.3.overInternalCap', null)
            ->where('internalCapExceeded', 1));
        $this->get(overviewUrl(['center' => $this->plant->id]))->assertInertia(fn (AssertableInertia $page) => $page->where('internalCapExceeded', 0));
    });

    it('reads the internal cap of each person\'s base center of today, not of where they marked that week, and a center with no cap has none (criterio 2.3)', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true, 'internal_overtime_cap_hours' => 2]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'internal_overtime_cap_hours' => 1]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id, 'mode' => CenterMode::Company, 'internal_overtime_cap_hours' => 0]);
        // Eva is based at the plant and worked the whole week at the offices: 2 h of overtime, past the plant's 1 h.
        $eva = overviewPerson($this->plant, 'Eva Mora', 'Supervisora');
        foreach ([[MarkType::Start, '2026-11-05 08:00'], [MarkType::End, '2026-11-05 18:00']] as [$type, $local]) {
            AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $eva->id, 'work_center_id' => $this->office->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc()]);
        }
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('people.data.0.overInternalCap', 1)
            ->where('people.data.2.overInternalCap', null)
            ->where('people.data.4.name', 'Eva Mora')
            ->where('people.data.4.center', 'Oficinas')
            ->where('people.data.4.overInternalCap', 1)
            ->where('internalCapExceeded', 2));
    });

    it('leaves the legal warnings as they are with an internal cap or without one (criterio 2.3)', function (): void {
        $this->actingAs($this->hr);
        $legal = fn (AssertableInertia $page) => $page
            ->where('counts.at_risk', 1)
            ->where('overtimeCap', ['near' => 0, 'over' => 0])
            ->where('people.data.0.flags', [])->where('people.data.0.atRisk', false)
            ->where('people.data.2.flags', ['day_over_12_hours', 'daily_overtime_over_4'])->where('people.data.2.atRisk', true);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $legal($page)->where('internalCapExceeded', 0));
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'internal_overtime_cap_hours' => 1]);
        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $legal($page)->where('internalCapExceeded', 2));
    });

    it('tells RH today, in each center\'s zone: who has not arrived, who came late and yesterday\'s days left with no end; of one center when narrowed, never of another company', function (): void {
        $starts = [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => null, 7 => null];
        foreach ([$this->ana, $this->bob, $this->carla] as $person) {
            AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'starts_by_weekday' => $starts]);
        }
        // Wednesday 11 November at 12:00: Bob started at 08:30; Ana and Carla have not; Dan's schedule has no start time.
        // Carla forgot to end Tuesday.
        foreach ([[$this->bob, '2026-11-11 08:30'], [$this->carla, '2026-11-10 08:00']] as [$person, $local]) {
            AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc()]);
        }
        $globex = Tenant::factory()->create();
        $stranger = EmployeeFactory::new()->create(['tenant_id' => $globex->id, 'work_center_id' => WorkCenter::factory()->for($globex)->create()->id]);
        AttendanceSchedule::factory()->create(['tenant_id' => $globex->id, 'employee_id' => $stranger->id, 'starts_by_weekday' => $starts]);
        workIn($this->tenant);
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('today', ['expected' => 3, 'arrived' => 1, 'notArrived' => 2, 'late' => 1, 'withoutStart' => 1, 'openYesterday' => 1, 'tolerance' => 10]));
        $this->get(overviewUrl(['center' => $this->office->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('today', ['expected' => 1, 'arrived' => 0, 'notArrived' => 1, 'late' => 0, 'withoutStart' => 1, 'openYesterday' => 1, 'tolerance' => 10]));
    });

    it('reads today\'s lateness with the tolerance of each person\'s base center, also on a visit, and names it only when the centers in view share it (criterio 4.1)', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'late_tolerance_minutes' => 10, 'centers_may_override' => true]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'late_tolerance_minutes' => 20]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id, 'mode' => CenterMode::Company, 'late_tolerance_minutes' => 0]);
        $starts = fn (int $start): array => [1 => $start, 2 => $start, 3 => $start, 4 => $start, 5 => $start, 6 => null, 7 => null];
        foreach ([$this->ana, $this->bob, $this->carla] as $person) {
            AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'starts_by_weekday' => $starts(480)]);
        }
        // Eva, of the plant, starts at 11:45: at 12:00 her base's 20 minutes have not passed yet.
        $eva = overviewPerson($this->plant, 'Eva Mora', 'Operadora');
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $eva->id, 'starts_by_weekday' => $starts(705)]);
        // Wednesday 11 November: Bob 15 minutes late at the plant, Ana 15 on a visit to the office, Carla 5 at the office.
        foreach ([[$this->bob, '08:15', null], [$this->ana, '08:15', $this->office->id], [$this->carla, '08:05', null]] as [$person, $local, $visit]) {
            AttendanceMark::factory()->create([
                'tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'visit_center_id' => $visit,
                'type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse("2026-11-11 {$local}", 'America/Mexico_City')->utc(),
            ]);
        }
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('today', ['expected' => 4, 'arrived' => 3, 'notArrived' => 0, 'late' => 1, 'withoutStart' => 1, 'openYesterday' => 0, 'tolerance' => null]));
        $this->get(overviewUrl(['center' => $this->plant->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('today', ['expected' => 3, 'arrived' => 2, 'notArrived' => 0, 'late' => 0, 'withoutStart' => 0, 'openYesterday' => 0, 'tolerance' => 20]));
    });

    it('reads the rules of the centers in one query more for each read, however many people, when the company lets its centers change them (criterio 4.1)', function (int $more): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'late_tolerance_minutes' => 20]);
        foreach (EmployeeFactory::new()->count($more)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]) as $person) {
            overviewDay($person, '2026-11-04 08:00', '2026-11-04 17:00');
        }
        $this->actingAs($this->hr);

        // The tolerance of «Hoy» and the internal cap of the week, each with the centers' rows.
        $this->expectsDatabaseQueryCount(OVERVIEW_QUERIES + 2);
        $this->get(overviewUrl())->assertOk();
    })->with(['a few' => [0], 'many more' => [30]]);

    it('tells RH how many of their people marked today on a visit at a center enabled for them, by where they are based, counts only (criterio 4.2)', function (): void {
        $visit = fn (Employee $person, string $local, ?string $center) => AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => MarkType::Start,
            'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'visit_center_id' => $center,
        ]);
        // Wednesday 11 November: Ana (Planta Norte) and Carla (Oficinas) started on a visit; Bob at his own center; Dan
        // visited yesterday, not today.
        $visit($this->ana, '2026-11-11 08:00', $this->office->id);
        $visit($this->carla, '2026-11-11 09:00', $this->plant->id);
        $visit($this->bob, '2026-11-11 08:30', null);
        $visit($this->dan, '2026-11-10 08:00', $this->plant->id);
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('visitingToday', 2));
        $this->get(overviewUrl(['center' => $this->office->id]))->assertInertia(fn (AssertableInertia $page) => $page->where('visitingToday', 1));
    });

    it('does not count a center that marks in the field as missing its zones', function (): void {
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]);
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('centersWithoutZones', 0));
    });

    it('narrows everything to one center', function (): void {
        $this->actingAs($this->hr);

        $this->get(overviewUrl(['center' => $this->office->id]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('center', ['id' => $this->office->id, 'name' => 'Oficinas'])
            ->where('counts', ['all' => 2, 'pending' => 2, 'disputed' => 0, 'confirmed' => 0, 'away' => 0, 'at_risk' => 1])
            ->where('centersWithoutZones', 1)
            ->where('people.total', 2));
    });

    it('answers 404 to a center archived, of another company or unknown', function (): void {
        $archived = WorkCenter::factory()->for($this->tenant)->archived()->create();
        $foreign = WorkCenter::factory()->for(Tenant::factory()->create())->create();
        $this->actingAs($this->hr);

        $this->get(overviewUrl(['center' => $archived->id]))->assertNotFound();
        $this->get(overviewUrl(['center' => $foreign->id]))->assertNotFound();
        $this->get(overviewUrl(['center' => 'nope']))->assertNotFound();
    });

    it('searches the people by name, without case or accents', function (): void {
        $this->actingAs($this->hr);

        $this->get(overviewUrl(['q' => 'DIAZ']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters', ['q' => 'DIAZ', 'status' => 'all'])
            ->where('people.total', 1)
            ->where('people.data.0.name', 'Bob Díaz')
            // The tabs keep counting the whole week.
            ->where('counts.all', 4));
    });

    it('counts the marks made without a connection that need RH: with flags, or that arrived more than 7 days ago; never a reviewed one nor another company\'s', function (): void {
        $arrived = fn (string $ago): CarbonImmutable => CarbonImmutable::now()->sub($ago);
        // Flagged and just arrived; with no flags, 8 days and 7 days and a minute ago: all three count.
        OfflineDeliveries::accepted($this->ana, '2026-11-02 09:00', flags: [ReviewFlag::NoPosition], receivedAt: $arrived('1 hour'));
        OfflineDeliveries::accepted($this->ana, '2026-11-02 09:01', receivedAt: $arrived('8 days'));
        OfflineDeliveries::accepted($this->bob, '2026-11-02 09:02', receivedAt: $arrived('7 days 1 minute'));
        // No flags, 6 days and exactly 7 days ago: not yet.
        OfflineDeliveries::accepted($this->bob, '2026-11-02 09:03', receivedAt: $arrived('6 days'));
        OfflineDeliveries::accepted($this->carla, '2026-11-02 09:04', receivedAt: $arrived('7 days'));
        // Flagged but already reviewed; a delivery that was not accepted.
        $reviewed = OfflineDeliveries::accepted($this->carla, '2026-11-02 09:05', flags: [ReviewFlag::WideInterval], receivedAt: $arrived('9 days'));
        MarkReviewFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'mark_id' => $reviewed->mark_id]);
        OfflineDeliveries::rejected($this->dan, '2026-11-02 09:06', App\Modules\Attendance\Enums\OfflineRejection::TicketExpired, $arrived('9 days'));
        // Another company's, old and flagged.
        $globex = Tenant::factory()->create();
        workIn($globex);
        OfflineDeliveries::accepted(EmployeeFactory::new()->create(['tenant_id' => $globex->id, 'work_center_id' => WorkCenter::factory()->for($globex)->create()->id]), '2026-11-02 09:00', flags: [ReviewFlag::NoPosition], receivedAt: $arrived('9 days'));
        workIn($this->tenant);
        $this->actingAs($this->hr);

        $response = $this->get(overviewUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('offlineNeedsReview', 3));

        // Only a number: nobody's name, no time, no flag.
        expect((string) $response->getContent())->not->toContain('no_position');
    });

    it('pages the people 25 at a time', function (): void {
        EmployeeFactory::new()->count(22)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $this->actingAs($this->hr);

        $this->get(overviewUrl(['page' => 2]))->assertInertia(fn (AssertableInertia $page) => $page->where('people.total', 26)->has('people.data', 1)->where('people.current_page', 2));
    });

    it('reads the overview in the same number of queries, however many people and marks', function (int $more): void {
        foreach (EmployeeFactory::new()->count($more)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]) as $person) {
            overviewDay($person, '2026-11-04 08:00', '2026-11-04 17:00');
        }
        $this->actingAs($this->hr);

        $this->expectsDatabaseQueryCount(OVERVIEW_QUERIES);
        $this->get(overviewUrl())->assertOk();
    })->with(['a few' => [0], 'many more' => [30]]);

    it('adds to the week under way what the last closed one lacks in a fixed number of queries', function (int $more): void {
        foreach (EmployeeFactory::new()->count($more)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]) as $person) {
            overviewDay($person, '2026-11-04 08:00', '2026-11-04 17:00');
        }
        $this->actingAs($this->hr);

        $this->expectsDatabaseQueryCount(OVERVIEW_QUERIES + LAST_CLOSED_QUERIES);
        $this->get(route('tenant.attendance.index', 'acme'))->assertOk();
    })->with(['a few' => [0], 'many more' => [30]]);
});

describe('a schedule that starts after the week shown', function (): void {
    it('says when it starts instead of that the person has none', function (): void {
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'valid_from' => '2026-11-16']);
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'valid_from' => '2026-11-09']);
        $this->actingAs($this->hr);

        $this->get(overviewUrl(['q' => 'Ana']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('people.data.0.hasSchedule', false)->where('people.data.0.scheduleStartsOn', '2026-11-09'));
        // The week it starts in is a week with it.
        $this->get(overviewUrl(['q' => 'Ana', 'week' => '2026-11-09']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('people.data.0.hasSchedule', true)->where('people.data.0.scheduleStartsOn', null));
    });
});

describe('a disputed week', function (): void {
    it('shows RH the reason, with the week\'s answer to resolve it', function (): void {
        $this->actingAs($this->hr);
        $answer = WeeklyConfirmation::query()->where('employee_id', $this->bob->id)->sole();

        $this->get(overviewUrl(['status' => 'disputed']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('people.data.0.dispute', ['id' => $answer->id, 'reason' => 'El martes salí a las 18:00, no a las 16:00.', 'resolution' => null]));
    });

    it('shows the reason and RH\'s note of a dispute already resolved, back to pending', function (): void {
        $answer = WeeklyConfirmation::query()->where('employee_id', $this->bob->id)->sole();
        resolve(ResolveDispute::class)->handle($answer->id, $this->hr->id, 'Revisamos el lector: salió a las 16:00.');
        $this->actingAs($this->hr);

        $this->get(overviewUrl(['status' => 'pending', 'q' => 'Bob']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('people.data.0.status', 'pending')
            ->where('people.data.0.dispute', ['id' => $answer->id, 'reason' => 'El martes salí a las 18:00, no a las 16:00.', 'resolution' => 'Revisamos el lector: salió a las 16:00.']));
    });

    it('tells a viewer that a week was disputed, never the reason nor RH\'s note: free text that may be medical', function (): void {
        $answer = WeeklyConfirmation::query()->where('employee_id', $this->bob->id)->sole();
        resolve(ResolveDispute::class)->handle($answer->id, $this->hr->id, 'Revisamos el lector: salió a las 16:00.');
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(overviewUrl(['q' => 'Bob']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('people.data.0.dispute', ['id' => $answer->id, 'reason' => null, 'resolution' => null]));
    });

    it('keeps in view the disputed week of a person who left, in their center, until RH resolves it', function (): void {
        $gone = EmployeeFactory::new()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Eva Ríos']);
        WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $gone->id, 'week_start' => '2026-11-02']);
        $this->actingAs($this->hr);

        $this->get(overviewUrl(['status' => 'disputed']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts.disputed', 2)
            ->where('people.data', fn ($people): bool => collect($people)->map(fn ($person): array => [$person['name'], $person['active']])->all() === [['Bob Díaz', true], ['Eva Ríos', false]]));
        $this->get(overviewUrl(['status' => 'disputed', 'center' => $this->office->id]))->assertInertia(fn (AssertableInertia $page) => $page->where('counts.disputed', 0));
    });

    it('does not bring back a person who left with a week that is not disputed', function (): void {
        $gone = EmployeeFactory::new()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Eva Ríos']);
        WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $gone->id, 'week_start' => '2026-11-02']);
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('counts.all', 4));
    });
});

describe('the people of a week gone by', function (): void {
    it('leaves out whoever was hired after the week, and counts them from the week of their hire', function (): void {
        overviewPerson($this->plant, 'Fede Gil', 'Operador')->update(['hired_on' => '2026-11-09']);
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('counts.all', 4)->where('counts.pending', 2));
        $this->get(overviewUrl(['week' => '2026-11-09']))->assertInertia(fn (AssertableInertia $page) => $page->where('counts.all', 5));
    });

    it('tells «Hoy» of today\'s people whatever week is shown, the one hired after it included', function (): void {
        $fede = overviewPerson($this->plant, 'Fede Gil', 'Operador');
        $fede->update(['hired_on' => '2026-11-09']);
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $fede->id, 'starts_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => null, 7 => null]]);
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('counts.all', 4)->where('today.expected', 1)->where('today.notArrived', 1));
        $this->get(overviewUrl(['week' => '2026-10-26']))->assertInertia(fn (AssertableInertia $page) => $page->where('today.expected', 1));
    });

    it('counts whoever was hired on the last day of the week in it', function (): void {
        overviewPerson($this->plant, 'Fede Gil', 'Operador')->update(['hired_on' => '2026-11-08']);
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('counts.all', 5));
    });

    it('keeps whoever left in the middle of the week and marked in it, and not in the weeks after', function (): void {
        $eva = overviewPerson($this->plant, 'Eva Ríos', 'Operadora');
        overviewDay($eva, '2026-11-03 08:00', '2026-11-03 16:00');
        $eva->update(['deactivated_at' => '2026-11-04 18:00:00', 'terminated_on' => '2026-11-04']);
        $this->actingAs($this->hr);

        $this->get(overviewUrl(['center' => $this->plant->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts.all', 3)->where('people.data.2.name', 'Eva Ríos')->where('people.data.2.active', false)->where('people.data.2.ordinaryMinutes', 480));
        $this->get(overviewUrl(['center' => $this->plant->id, 'week' => '2026-11-09']))->assertInertia(fn (AssertableInertia $page) => $page->where('counts.all', 2));
    });

    it('names the center a person has when they also marked in it, whatever else they marked in', function (): void {
        // The last of every id: the center they have would come after any other in their order.
        $store = WorkCenter::factory()->for($this->tenant)->create(['id' => 'ffffffff-ffff-4fff-bfff-ffffffffffff', 'name' => 'Bodega']);
        AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $store->id]);
        $gil = overviewPerson($store, 'Gil Mora', 'Operador');
        foreach ([[$this->office, '2026-11-04'], [$store, '2026-11-05']] as [$center, $date]) {
            foreach ([[MarkType::Start, "{$date} 08:00"], [MarkType::End, "{$date} 16:00"]] as [$type, $local]) {
                AttendanceMark::factory()->create([
                    'tenant_id' => $this->tenant->id, 'employee_id' => $gil->id, 'work_center_id' => $center->id, 'type' => $type,
                    'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
                ]);
            }
        }
        $this->actingAs($this->hr);

        $this->get(overviewUrl(['q' => 'Gil']))->assertInertia(fn (AssertableInertia $page) => $page->where('people.data.0.center', 'Bodega'));
    });

    it('counts a person who moved in the center where they marked that week, not in the one they have today', function (): void {
        $gil = overviewPerson($this->office, 'Gil Mora', 'Operador');
        foreach ([[MarkType::Start, '2026-11-04 08:00'], [MarkType::End, '2026-11-04 16:00']] as [$type, $local]) {
            AttendanceMark::factory()->create([
                'tenant_id' => $this->tenant->id, 'employee_id' => $gil->id, 'work_center_id' => $this->plant->id, 'type' => $type,
                'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
            ]);
        }
        $this->actingAs($this->hr);

        $this->get(overviewUrl(['center' => $this->plant->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts.all', 3)->where('people.data.2.name', 'Gil Mora')->where('people.data.2.center', 'Planta Norte'));
        $this->get(overviewUrl(['center' => $this->office->id]))->assertInertia(fn (AssertableInertia $page) => $page->where('counts.all', 2));
        // With nothing marked in a week, a person is of the center they have today.
        $this->get(overviewUrl(['center' => $this->office->id, 'week' => '2026-11-09']))->assertInertia(fn (AssertableInertia $page) => $page->where('counts.all', 3));
    });
});

describe('the week', function (): void {
    it('takes the week of any of its days, Monday to Sunday', function (string $day, string $start): void {
        $this->actingAs($this->hr);

        $this->get(overviewUrl(['week' => $day]))->assertInertia(fn (AssertableInertia $page) => $page->where('week.start', $start));
    })->with([
        'a Sunday, the last day of its week' => ['2026-11-08', '2026-11-02'],
        'a Monday, the first of the next' => ['2026-10-26', '2026-10-26'],
        'not a date, the week under way' => ['yesterday', '2026-11-09'],
    ]);

    it('shows the week in course, with no next one, and never a week to come', function (string $day): void {
        $this->actingAs($this->hr);

        $this->get(overviewUrl(['week' => $day]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week', ['start' => '2026-11-09', 'end' => '2026-11-15', 'over' => false, 'previous' => '2026-11-02', 'next' => null])
            ->where('counts.pending', 4));
    })->with(['this week' => ['2026-11-09'], 'a week to come' => ['2026-12-07']]);
});

describe('who sees it', function (): void {
    it('lets a viewer read it, without changing anything', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(overviewUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canManage', false)->where('people.total', 4)->has('today')->has('overtimeCap'));
    });

    it('keeps the committee out', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Committee));

        $this->get(overviewUrl())->assertForbidden();
    });

    it('answers 404 to a union account', function (): void {
        $union = Tenant::factory()->union()->create();
        $this->actingAs(memberOf($union, TenantRole::Owner));

        $this->get(route('tenant.attendance.index', $union->slug))->assertNotFound();
    });

    it('never counts or lists the people of another company', function (): void {
        $globex = Tenant::factory()->create();
        $theirs = WorkCenter::factory()->for($globex)->create();
        $outsider = EmployeeFactory::new()->create(['tenant_id' => $globex->id, 'work_center_id' => $theirs->id]);
        WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $globex->id, 'employee_id' => $outsider->id, 'week_start' => '2026-11-02']);
        workIn($this->tenant);
        $this->actingAs($this->hr);

        $this->get(overviewUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('counts.all', 4)->where('counts.confirmed', 1)->where('hasCenters', true));
    });
});

it('shows an empty company with nothing to count', function (): void {
    $empty = Tenant::factory()->create(['slug' => 'nueva']);
    $this->actingAs(memberOf($empty, TenantRole::Owner));

    $this->get(route('tenant.attendance.index', 'nueva'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('counts', ['all' => 0, 'pending' => 0, 'disputed' => 0, 'confirmed' => 0, 'away' => 0, 'at_risk' => 0])
        ->where('pendingCorrections', 0)
        ->where('offlineNeedsReview', 0)
        ->where('centersWithoutZones', 0)
        ->where('people.total', 0)
        ->where('hasCenters', false));
});
