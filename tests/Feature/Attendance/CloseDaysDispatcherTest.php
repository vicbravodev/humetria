<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\DispatchCloseDays;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Events\DayClosed;
use App\Modules\Attendance\Jobs\CloseCenterDays;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Support\LocalRuns;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

mutates(DispatchCloseDays::class, CloseCenterDays::class, LocalRuns::class, App\Modules\Attendance\Actions\CloseDays::class);

/*
 * The nightly close by center (design of time zones §4, phase 3): a dispatcher every 15 minutes queues, for each center whose
 * local time passed 00:15, one job for that local day; a row unique by task, center and local date makes it exactly once,
 * whatever ticks were missed, ran twice or were retried, and wherever the server's clock is.
 */
beforeEach(function (): void {
    Queue::fake([CloseCenterDays::class]);
    $this->tenant = Tenant::factory()->create();
    $this->cancun = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Cancun']);
    $this->mexico = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Mexico_City']);
    $this->tijuana = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Tijuana']);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->mexico->id]);
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id]);
});

/**
 * The centers whose close was queued, and for which local date.
 *
 * @return array<string, string>
 */
function queuedCloses(): array
{
    return Queue::pushed(CloseCenterDays::class)->mapWithKeys(fn (CloseCenterDays $job): array => [$job->workCenterId => $job->localDate])->all();
}

it('queues each center once its own clock passed 00:15, east to west', function (): void {
    // The night of the 10th already ran everywhere.
    foreach ([$this->cancun, $this->mexico, $this->tijuana] as $center) {
        LocalRuns::claim(DispatchCloseDays::TASK, $center->id, '2026-11-10');
    }
    // Wednesday 11 November: 05:20 UTC is 00:20 in Cancún, 23:20 of the 10th in Mexico City, 21:20 in Tijuana.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 05:20', 'UTC'));
    resolve(DispatchCloseDays::class)->handle();
    expect(queuedCloses())->toBe([$this->cancun->id => '2026-11-11']);

    $this->travelTo(CarbonImmutable::parse('2026-11-11 06:20', 'UTC'));
    resolve(DispatchCloseDays::class)->handle();
    expect(queuedCloses())->toBe([$this->cancun->id => '2026-11-11', $this->mexico->id => '2026-11-11']);

    $this->travelTo(CarbonImmutable::parse('2026-11-11 08:20', 'UTC'));
    resolve(DispatchCloseDays::class)->handle();
    expect(queuedCloses())->toHaveCount(3)->and(queuedCloses()[$this->tijuana->id])->toBe('2026-11-11');
});

it('waits until 00:15 of the center, not a minute earlier', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 00:14:59', 'America/Mexico_City'));
    resolve(DispatchCloseDays::class)->handle();
    expect(queuedCloses())->not->toHaveKey($this->mexico->id);

    $this->travelTo(CarbonImmutable::parse('2026-11-11 00:15:00', 'America/Mexico_City'));
    resolve(DispatchCloseDays::class)->handle();
    expect(queuedCloses())->toHaveKey($this->mexico->id);
});

it('queues a center exactly once per local day, however many ticks run', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 08:20', 'UTC'));

    foreach (range(1, 3) as $tick) {
        resolve(DispatchCloseDays::class)->handle();
        $this->travel(15)->minutes();
    }

    Queue::assertPushed(CloseCenterDays::class, 3);
    expect(DB::table('local_runs')->count())->toBe(3);
});

it('catches up a day whose early ticks were missed, and queues the next day again', function (): void {
    // The first tick of the day comes at 09:00 in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 09:00', 'America/Mexico_City'));
    resolve(DispatchCloseDays::class)->handle();
    $this->travelTo(CarbonImmutable::parse('2026-11-12 00:30', 'America/Mexico_City'));
    resolve(DispatchCloseDays::class)->handle();

    Queue::assertPushed(CloseCenterDays::class, fn (CloseCenterDays $job): bool => $job->workCenterId === $this->mexico->id && $job->localDate === '2026-11-11');
    Queue::assertPushed(CloseCenterDays::class, fn (CloseCenterDays $job): bool => $job->workCenterId === $this->mexico->id && $job->localDate === '2026-11-12');
});

it('queues nothing for a company with no registro', function (): void {
    $other = Tenant::factory()->create();
    WorkCenter::factory()->for($other)->create();
    $this->travelTo(CarbonImmutable::parse('2026-11-11 12:00', 'UTC'));

    resolve(DispatchCloseDays::class)->handle();

    expect(Queue::pushed(CloseCenterDays::class)->every(fn (CloseCenterDays $job): bool => $job->tenantId === $this->tenant->id))->toBeTrue();
});

it('reads only the marks of the last 15 days to find the companies with no schedule to close', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 12:00', 'UTC'));
    // Both mark with no schedule: Globex last on the 15th (15 days ago), Initech on the 14th, before anything a night reads.
    $companyMarkedOn = function (string $day): Tenant {
        $tenant = Tenant::factory()->create();
        $center = WorkCenter::factory()->for($tenant)->create();
        AttendanceMark::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id])->id,
            'work_center_id' => $center->id, 'type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse("{$day} 11:59", 'UTC')->addMinute()]);

        return $tenant;
    };
    $globex = $companyMarkedOn('2026-11-15');
    $initech = $companyMarkedOn('2026-11-14');

    resolve(DispatchCloseDays::class)->handle();

    $tenants = Queue::pushed(CloseCenterDays::class)->map(fn (CloseCenterDays $job): string => $job->tenantId)->unique()->values()->all();
    expect($tenants)->toContain($this->tenant->id)->toContain($globex->id)->not->toContain($initech->id);
});

it('closes, in the job, the day before yesterday of the center\'s local date, whenever the job runs', function (): void {
    Event::fake([DayClosed::class]);
    Log::spy();
    $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->tijuana->id]);
    AttendanceMark::factory()->create([
        'tenant_id' => $this->tenant->id, 'employee_id' => $bob->id, 'work_center_id' => $this->tijuana->id, 'type' => MarkType::Start,
        'marked_at' => CarbonImmutable::parse('2026-11-09 09:00', 'America/Tijuana'), 'timezone' => 'America/Tijuana',
    ]);
    // Queued for the 11th, run late, on the 12th: still the 9th is closed.
    $this->travelTo(CarbonImmutable::parse('2026-11-12 10:00', 'America/Tijuana'));

    (new CloseCenterDays($this->tenant->id, $this->tijuana->id, '2026-11-11'))->handle(resolve(App\Modules\Attendance\Actions\CloseDays::class));

    Event::assertDispatched(DayClosed::class, fn (DayClosed $event): bool => $event->employeeId === $bob->id && $event->date === '2026-11-09');
    Event::assertNotDispatched(DayClosed::class, fn (DayClosed $event): bool => $event->date === '2026-11-10');
});

it('retries a job that failed, a few times apart', function (): void {
    $job = new CloseCenterDays($this->tenant->id, $this->mexico->id, '2026-11-11');

    expect($job->tries)->toBe(3)->and($job->backoff)->toBe([60, 300]);
});

it('reports the failure of one company and still queues the others', function (): void {
    Exceptions::fake();
    $globex = Tenant::factory()->create();
    AttendanceSchedule::factory()->create(['tenant_id' => $globex->id, 'employee_id' => EmployeeFactory::new()->create(['tenant_id' => $globex->id])->id]);
    failToEnter($globex->id);
    // 08:20 UTC is past 00:15 in Cancún, Mexico City and Tijuana (00:20 there).
    $this->travelTo(CarbonImmutable::parse('2026-11-11 08:20', 'UTC'));

    expect(resolve(DispatchCloseDays::class)->handle())->toBe(3);

    Exceptions::assertReported(fn (RuntimeException $failure): bool => $failure->getMessage() === 'The company could not be entered.');
});

it('gives the claim back when the queue refuses the close, so the next tick queues that day again', function (): void {
    Exceptions::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-11 00:20', 'America/Mexico_City'));
    $working = Queue::getFacadeRoot();
    Queue::swap(new class(app()) extends Illuminate\Support\Testing\Fakes\QueueFake
    {
        public function push($job, $data = '', $queue = null)
        {
            throw new RuntimeException('The queue is down.');
        }
    });

    resolve(DispatchCloseDays::class)->handle();

    // The first center refused stops its company: no center keeps a claim it did not queue.
    expect(DB::table('local_runs')->count())->toBe(0);
    Exceptions::assertReported(fn (RuntimeException $failure): bool => $failure->getMessage() === 'The queue is down.');

    Queue::swap($working);
    $this->travel(15)->minutes();
    resolve(DispatchCloseDays::class)->handle();

    // 00:35 in Mexico City, 01:35 in Cancún: both queue the 11th; Tijuana, at 22:35, its 10th.
    expect(queuedCloses())->toEqual([$this->cancun->id => '2026-11-11', $this->mexico->id => '2026-11-11', $this->tijuana->id => '2026-11-10']);
});

it('gives the claim back once a close failed for good, so the next tick that day queues it again', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 00:20', 'America/Mexico_City'));
    resolve(DispatchCloseDays::class)->handle();
    $job = Queue::pushed(CloseCenterDays::class, fn (CloseCenterDays $job): bool => $job->workCenterId === $this->mexico->id)->sole();
    $others = DB::table('local_runs')->count();

    $job->failed(new RuntimeException('The roster went away.'));

    expect(DB::table('local_runs')->count())->toBe($others - 1)
        ->and(DB::table('local_runs')->where('scope_id', $this->mexico->id)->exists())->toBeFalse();
    $this->travel(15)->minutes();
    resolve(DispatchCloseDays::class)->handle();
    expect(Queue::pushed(CloseCenterDays::class, fn (CloseCenterDays $job): bool => $job->workCenterId === $this->mexico->id && $job->localDate === '2026-11-11'))->toHaveCount(2);
});
