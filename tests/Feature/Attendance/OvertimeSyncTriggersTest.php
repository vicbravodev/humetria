<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\DispatchOvertimeSync;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Jobs\SyncOvertime;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\OvertimeDay;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Queue;

/*
 * When the days with overtime of criterio 2.10 are brought up to the marks (the design's Sincronización): the whole history
 * when the authorization is turned on, the last five weeks every night, and a person's own weeks when their marks, their
 * schedule or their center change. Never while nobody has to authorize.
 */
mutates(SyncOvertime::class, DispatchOvertimeSync::class);

beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Mexico_City']);
    $this->ana = syncPerson($this->plant);
});

/** A person of the center with the factory's schedule: eight hours Monday to Friday. */
function syncPerson(WorkCenter $center): Employee
{
    $person = EmployeeFactory::new()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id]);
    AttendanceSchedule::factory()->create(['tenant_id' => $center->tenant_id, 'employee_id' => $person->id, 'valid_from' => '2026-01-01']);

    return $person;
}

/** A mark of `$person` at a local time of Mexico City. */
function syncMark(Employee $person, MarkType $type, string $local): AttendanceMark
{
    return AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id,
        'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
    ]);
}

/** A nine-hour day of `$person` on `$date`: one hour of overtime. */
function syncLongDay(Employee $person, string $date): void
{
    syncMark($person, MarkType::Start, "{$date} 09:00");
    syncMark($person, MarkType::End, "{$date} 18:00");
}

/** The company's policy with the authorization `$required`. */
function syncPolicy(Tenant $tenant, bool $required, bool $centersMayOverride = false): void
{
    AttendancePolicy::factory()->create(['tenant_id' => $tenant->id, 'overtime_requires_authorization' => $required, 'centers_may_override' => $centersMayOverride]);
}

/** Runs `$job` here, with the queue faked for the jobs it queues. */
function syncRun(SyncOvertime $job): void
{
    app()->call($job->handle(...));
}

/** @return list<string> the dates with a row of `$person` */
function syncedDates(Employee $person): array
{
    return OvertimeDay::query()->where('employee_id', $person->id)->orderBy('date')->pluck('date')->all();
}

it('syncs the whole history of everyone who marked, leavers included, twelve weeks per job', function (): void {
    $luis = syncPerson($this->plant);
    // The first mark's week (from the day before it, for the zones) starts on 25 May: 14 August closes its twelfth week and
    // 17 August opens the thirteenth, which the next job takes.
    syncLongDay($this->ana, '2026-06-01');
    syncLongDay($this->ana, '2026-08-14');
    syncLongDay($this->ana, '2026-08-17');
    syncLongDay($this->ana, '2026-11-09');
    syncLongDay($luis, '2026-10-05');
    $luis->update(['deactivated_at' => now(), 'terminated_on' => '2026-10-31']);

    SyncOvertime::dispatch($this->tenant->id);

    expect(syncedDates($this->ana))->toBe(['2026-06-01', '2026-08-14', '2026-08-17', '2026-11-09'])
        ->and(syncedDates($luis))->toBe(['2026-10-05']);
});

it('takes a person from their first mark and queues the next twelve weeks after its own', function (): void {
    syncLongDay($this->ana, '2026-06-03');
    Queue::fake();

    syncRun(new SyncOvertime($this->tenant->id, [$this->ana->id]));

    // The first mark's Monday was 1 June (a day before it, for the zones): twelve weeks to 23 August.
    expect(syncedDates($this->ana))->toBe(['2026-06-03']);
    Queue::assertPushed(SyncOvertime::class, 1);
    Queue::assertPushed(SyncOvertime::class, fn (SyncOvertime $job): bool => $job->tenantId === $this->tenant->id && $job->employeeIds === [$this->ana->id] && $job->from === '2026-08-24');
});

it('queues nothing after the job that reaches this week', function (): void {
    syncLongDay($this->ana, '2026-11-09');
    Queue::fake();

    syncRun(new SyncOvertime($this->tenant->id, [$this->ana->id], '2026-08-24'));

    expect(syncedDates($this->ana))->toBe(['2026-11-09']);
    Queue::assertNothingPushed();
});

it('splits the company in jobs of fifty people with the same start, and leaves out who has not marked since', function (): void {
    $people = collect(range(1, 50))->map(fn (): Employee => EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]));
    $people->each(fn (Employee $person) => syncMark($person, MarkType::Start, '2026-11-02 09:00'));
    syncMark($this->ana, MarkType::Start, '2026-11-02 09:00');
    $gone = syncPerson($this->plant);
    syncMark($gone, MarkType::Start, '2026-09-01 09:00');
    Queue::fake();

    syncRun(new SyncOvertime($this->tenant->id, null, '2026-10-07'));

    $ids = $people->pluck('id')->push($this->ana->id)->sort()->values()->all();
    Queue::assertPushed(SyncOvertime::class, 2);
    Queue::assertPushed(SyncOvertime::class, fn (SyncOvertime $job): bool => $job->employeeIds === array_slice($ids, 0, 50) && $job->from === '2026-10-07');
    Queue::assertPushed(SyncOvertime::class, fn (SyncOvertime $job): bool => $job->employeeIds === array_slice($ids, 50) && $job->from === '2026-10-07');
});

it('syncs nothing for a company without Asistencia', function (): void {
    syncLongDay($this->ana, '2026-11-09');
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));

    SyncOvertime::dispatch($this->tenant->id, [$this->ana->id]);

    expect(syncedDates($this->ana))->toBe([]);
});

it('every night queues the last five weeks of each company with Asistencia where the company or a center asks to authorize', function (): void {
    syncPolicy($this->tenant, true);
    syncMark($this->ana, MarkType::Start, '2026-11-09 09:00');
    $loose = Tenant::factory()->create();
    workIn($loose);
    syncMark(syncPerson(WorkCenter::factory()->for($loose)->create()), MarkType::Start, '2026-11-09 09:00');
    $withoutModule = Tenant::factory()->create();
    workIn($withoutModule);
    syncPolicy($withoutModule, true);
    syncMark(syncPerson(WorkCenter::factory()->for($withoutModule)->create()), MarkType::Start, '2026-11-09 09:00');
    resolve(CompanyModules::class)->syncPlan($withoutModule->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));
    Queue::fake();

    $this->artisan('attendance:dispatch-overtime-sync')->assertSuccessful();

    Queue::assertPushed(SyncOvertime::class, 1);
    Queue::assertPushed(SyncOvertime::class, fn (SyncOvertime $job): bool => $job->tenantId === $this->tenant->id && $job->employeeIds === null && $job->from === '2026-10-07');
});
