<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Support\PunchWorkerDay;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;
use App\Modules\WorkerAccess\Enums\EntryVia;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\WorkerSections;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\AttendanceMarkFactory;
use Database\Factories\Organization\EmployeeFactory;
use Inertia\Testing\AssertableInertia as Assert;

mutates(WorkerSections::class, PunchWorkerDay::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);
    $this->beto = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beto Ruiz']);
    // A company whose tools offer nothing of their own here (no NOM-037, no registro de jornada): only the tools of each test.
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));
});

/** A section that answers `$answer` for the person it is asked about, tagged as every module tags theirs. */
function workerSection(string $name, Closure $answer): void
{
    app()->bind($name, fn (): WorkerSection => new readonly class($answer) implements WorkerSection
    {
        public function __construct(private Closure $answer) {}

        public function for(WorkerIdentity $person): ?WorkerSectionLink
        {
            return ($this->answer)($person);
        }
    });
    app()->tag([$name], 'worker.sections');
}

/** @return list<array<string, mixed>> The sections of the start page of the session open now. */
function homeSections(): array
{
    $sections = [];
    test()->get(route('worker.home', 'acme'))->assertOk()->assertInertia(function (Assert $page) use (&$sections): void {
        $page->component('worker-access/home');
        $sections = $page->toArray()['props']['sections'];
    });

    return $sections;
}

it('lists what each tool offers the person, in the fixed order of the start, with what waits in each', function (): void {
    workerSection('test.vacations', fn (WorkerIdentity $person): WorkerSectionLink => new WorkerSectionLink('vacations', 'Mis vacaciones', 'Su saldo.', '/me/acme/vacations', 2));
    workerSection('test.telework', fn (WorkerIdentity $person): WorkerSectionLink => new WorkerSectionLink('telework', 'Su teletrabajo', 'Sus pendientes.', '/me/acme/telework'));
    workerSection('test.unknown', fn (WorkerIdentity $person): WorkerSectionLink => new WorkerSectionLink('something-new', 'Algo nuevo', 'Al final.', '/me/acme/new'));
    workerSection('test.attendance', fn (WorkerIdentity $person): WorkerSectionLink => new WorkerSectionLink('attendance', 'Marcar', 'Su entrada.', '/me/acme/punch'));
    enteredAs($this->ana->id);

    expect(homeSections())->toBe([
        ['key' => 'telework', 'label' => 'Su teletrabajo', 'description' => 'Sus pendientes.', 'href' => '/me/acme/telework', 'pending' => null],
        ['key' => 'attendance', 'label' => 'Marcar', 'description' => 'Su entrada.', 'href' => '/me/acme/punch', 'pending' => null],
        ['key' => 'vacations', 'label' => 'Mis vacaciones', 'description' => 'Su saldo.', 'href' => '/me/acme/vacations', 'pending' => 2],
        ['key' => 'something-new', 'label' => 'Algo nuevo', 'description' => 'Al final.', 'href' => '/me/acme/new', 'pending' => null],
    ]);
});

it('asks each tool about the person of the session only, and leaves out the tools with nothing for them', function (): void {
    workerSection('test.mine', fn (WorkerIdentity $person): ?WorkerSectionLink => $person->employeeId === $this->ana->id
        ? new WorkerSectionLink('team', "Equipo de {$person->personName}", 'Su equipo.', '/me/acme/team') : null);
    workerSection('test.theirs', fn (WorkerIdentity $person): ?WorkerSectionLink => $person->employeeId === $this->beto->id
        ? new WorkerSectionLink('seating', 'Ley Silla de Beto Ruiz', 'De otra persona.', '/me/acme/seating') : null);
    enteredAs($this->ana->id);

    expect(array_column(homeSections(), 'label'))->toBe(['Equipo de Ana López']);
    $this->get(route('worker.home', 'acme'))->assertDontSee('Beto Ruiz');
});

it('keeps the start open when a tool fails: the others are still listed and the failure is reported', function (): void {
    workerSection('test.broken', fn (WorkerIdentity $person): never => throw new RuntimeException('broken tool'));
    workerSection('test.team', fn (WorkerIdentity $person): WorkerSectionLink => new WorkerSectionLink('team', 'Mi equipo', 'Su equipo.', '/me/acme/team'));
    $reported = [];
    app(Illuminate\Contracts\Debug\ExceptionHandler::class)->reportable(function (RuntimeException $exception) use (&$reported): void {
        $reported[] = $exception->getMessage();
    });
    enteredAs($this->ana->id);

    expect(array_column(homeSections(), 'key'))->toBe(['team'])->and($reported)->toBe(['broken tool']);
});

it('lists nothing while no tool offers anything, and still lets the person leave and add a key', function (): void {
    enteredAs($this->ana->id, EntryVia::Key, 'key-1');

    $this->get(route('worker.home', 'acme'))->assertInertia(fn (Assert $page) => $page->component('worker-access/home')
        ->where('sections', [])
        ->where('leaveUrl', route('worker.leave', 'acme'))
        ->where('keyUrl', route('worker.key.show', 'acme'))
        ->etc());
});

it('reads the start with the same queries whatever the tools offer', function (int $tools): void {
    foreach (range(1, $tools) as $index) {
        workerSection("test.tool{$index}", fn (WorkerIdentity $person): WorkerSectionLink => new WorkerSectionLink("tool{$index}", 'Herramienta', 'Algo.', '/me/acme/tool'));
    }
    enteredAs($this->ana->id);

    $this->expectsDatabaseQueryCount(WORKER_HOME_QUERIES);

    $this->get(route('worker.home', 'acme'))->assertOk();
})->with([1, 5]);

/**
 * The company of the slug, the session (the person's state and the person) and the person's keys; whether the person
 * has an onboarding file in progress (Mi ingreso, which reads the company only for one who has); then the
 * company again (its row and its tools) for each tool that asks whether it has the module: Telework, Marcar, Mi equipo, Mis
 * vacaciones (which also asks whether the company opened Vacaciones), Mis gastos (the person and whether their work center
 * has Gastos on), Mi puesto de pie, Política por confirmar, Avisos y
 * resultados de su centro, Nos dijeron / Haremos, Retroalimentación de mi equipo and Apoyo; whether the person is marked as
 * hiring manager (Contratación, which reads the company only for one who is); whether the company has a vacancy open for
 * its people (Vacantes internas, which reads the company only when it has); then the open invitations of the
 * person to a NOM-035 evaluation, to a climate or pulse survey and to a custom survey, and the complaints channel, which read
 * the company only when there is something to show; and once more the company (its row and its tools) to know whether it has
 * Asistencia, which is what the device key of the app is for.
 */
const WORKER_HOME_QUERIES = 39;

it('tells the start whether the person already has a key in use, so it offers another device instead of a first key', function (string $case, bool $has): void {
    match ($case) {
        'none' => null,
        'in use' => WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]),
        'revoked' => WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr']),
        'of someone else' => WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->beto->id]),
    };
    enteredAs($this->ana->id, EntryVia::IssuedLink);

    $this->get(route('worker.home', 'acme'))->assertInertia(fn (Assert $page) => $page->where('hasKey', $has)->etc());
})->with([
    'no key' => ['none', false],
    'a key in use' => ['in use', true],
    'only a revoked key' => ['revoked', false],
    'a key of someone else' => ['of someone else', false],
]);

describe('the device key of the app (plan B)', function (): void {
    it('gives the start the slug and the addresses to register a key, with the proof step of the person', function (string $mode): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations', 'attendance'], CarbonImmutable::now(config('app.display_timezone')));
        $key = $mode === 'key' ? WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]) : null;
        $this->ana->forceFill(['email' => 'ana@acme.mx'])->save();
        enteredAs($this->ana->id, $key === null ? EntryVia::IssuedLink : EntryVia::Key, $key?->id);

        $this->get(route('worker.home', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('worker-access/home')
            ->where('slug', 'acme')
            ->where('deviceKey.optionsUrl', route('worker.device-key.options', 'acme'))
            ->where('deviceKey.storeUrl', route('worker.device-key.store', 'acme'))
            ->where('deviceKey.proof.mode', $mode)
            ->where('deviceKey.proof.optionsUrl', route('worker.proof.options', 'acme'))
            ->etc());
    })->with(['key', 'code']);

    it('offers no device key to a company without attendance: it only serves to mark', function (): void {
        enteredAs($this->ana->id);

        $this->get(route('worker.home', 'acme'))->assertInertia(fn (Assert $page) => $page->where('slug', 'acme')->where('deviceKey', null)->etc());
    });

    it('does not bring it to the entrance without a session, which names nobody', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));

        $this->get(route('worker.home', 'acme'))->assertInertia(fn (Assert $page) => $page->component('worker-access/enter')->missing('deviceKey')->missing('slug')->etc());
    });
});

describe('the Marcar tab', function (): void {
    it('gives the start where Marcar is when the company has attendance', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations', 'attendance'], CarbonImmutable::now(config('app.display_timezone')));
        enteredAs($this->ana->id);

        $this->get(route('worker.home', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('punchUrl', route('attendance.device.punch.show', 'acme'))->etc());
    });

    it('gives it nothing for a company without attendance: the tab does not exist there', function (): void {
        enteredAs($this->ana->id);

        $this->get(route('worker.home', 'acme'))->assertInertia(fn (Assert $page) => $page->where('punchUrl', null)->etc());
    });
});

describe('the day on the start', function (): void {
    beforeEach(function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations', 'attendance'], CarbonImmutable::now(config('app.display_timezone')));
    });

    /** The day the start tells the session open now. */
    function homeDay(): mixed
    {
        $day = null;
        test()->get(route('worker.home', 'acme'))->assertOk()->assertInertia(function (Assert $page) use (&$day): void {
            $day = $page->toArray()['props']['day'];
        });

        return $day;
    }

    it('says nothing of a day for a company without attendance', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));
        enteredAs($this->ana->id);

        expect(homeDay())->toBeNull();
    });

    it('tells a person who has not marked their center and that the start is next', function (): void {
        enteredAs($this->ana->id);

        expect(homeDay())->toBe(['center' => WorkCenter::query()->findOrFail($this->ana->work_center_id)->name, 'marks' => [], 'next' => ['start']]);
    });

    it('tells their own marks of the day, with the instant of each, and what may come next', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-11-25 15:00:00', 'UTC'));
        $start = AttendanceMarkFactory::new()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->ana->work_center_id, 'type' => MarkType::Start, 'marked_at' => now()->subHours(3)]);
        AttendanceMarkFactory::new()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->beto->id, 'work_center_id' => $this->beto->work_center_id, 'type' => MarkType::End, 'marked_at' => now()->subHour()]);
        enteredAs($this->ana->id);

        expect(homeDay())->toBe(['center' => WorkCenter::query()->findOrFail($this->ana->work_center_id)->name, 'marks' => [['type' => 'start', 'time' => '06:00', 'at' => $start->marked_at->getTimestampMs()]], 'next' => ['break_start', 'end']]);
    });

    it('gives the start the server clock and where the week is seen, so the hours count with the server\'s time', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-11-25 15:00:00', 'UTC'));
        enteredAs($this->ana->id);

        $this->get(route('worker.home', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('now', CarbonImmutable::parse('2026-11-25 15:00:00', 'UTC')->getTimestampMs())
            ->where('weekUrl', route('attendance.device.week.show', 'acme'))
            ->etc());
    });

    it('gives no week without attendance', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));
        enteredAs($this->ana->id);

        $this->get(route('worker.home', 'acme'))->assertInertia(fn (Assert $page) => $page->where('weekUrl', null)->etc());
    });
});
