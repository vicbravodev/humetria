<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\PunchWorkerDay;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Contracts\PortalFrame;
use App\Modules\WorkerAccess\Contracts\WorkerDays;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;
use App\Modules\WorkerAccess\Enums\EntryVia;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\CompanyPortalFrame;
use App\Modules\WorkerAccess\Support\KnownPerson;
use App\Modules\WorkerAccess\Support\WorkerSections;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\AttendanceMarkFactory;
use Database\Factories\Organization\EmployeeFactory;
use Inertia\Testing\AssertableInertia as Assert;

mutates(WorkerSections::class, PunchWorkerDay::class, CompanyPortalFrame::class);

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
        $sections = $page->toArray()['props']['frame']['sections'];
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

it('lists nothing while no tool offers anything, and Cuenta still lets the person leave and add a key', function (): void {
    enteredAs($this->ana->id, EntryVia::Key, 'key-1');

    $this->get(route('worker.home', 'acme'))->assertInertia(fn (Assert $page) => $page->component('worker-access/home')
        ->where('frame.sections', [])
        ->where('frame.pending', 0)
        ->etc());
    $this->get(route('worker.account', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('worker-access/account')
        ->where('company', 'Acme')
        ->where('name', 'Ana López')
        ->where('leaveUrl', route('worker.leave', 'acme'))
        ->where('keyUrl', route('worker.key.show', 'acme'))
        ->where('frame.pending', 0)
        ->missing('weekUrl')
        ->etc());
});

describe('Marcar is the Inicio where the company keeps the registro de jornada', function (): void {
    beforeEach(function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations', 'attendance'], CarbonImmutable::now(config('app.display_timezone')));
    });

    it('sends the person of the session to Marcar, whichever way they entered', function (EntryVia $via): void {
        enteredAs($this->ana->id, $via);

        $this->get(route('worker.home', 'acme'))->assertRedirect(route('attendance.device.punch.show', 'acme'));
        $this->get(route('attendance.device.punch.show', 'acme'))->assertOk();
    })->with([EntryVia::Key, EntryVia::IssuedLink, EntryVia::RequestedLink]);

    it('keeps the start for a company without it', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));
        enteredAs($this->ana->id);

        $this->get(route('worker.home', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('worker-access/home')->etc());
    });

    it('shows a visitor the entrance that names nobody, even on a phone that remembers the person', function (): void {
        $this->get(route('worker.home', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('worker-access/enter')->etc());

        $key = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $known = json_encode(['t' => $this->tenant->id, 'e' => $this->ana->id, 'k' => $key->id, 'at' => now()->getTimestamp()], JSON_THROW_ON_ERROR);
        // The phone does remember her: Marcar greets her by name.
        $this->withCookie(KnownPerson::COOKIE, $known)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (Assert $page) => $page->where('person.name', 'Ana López')->etc());

        $this->withCookie(KnownPerson::COOKIE, $known)->get(route('worker.home', 'acme'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('worker-access/enter')->etc())
            ->assertDontSee('Ana López');
    });
});

describe('Pendientes and Cuenta, pages of their own', function (): void {
    it('sends a visitor to enter, keeping the page to take them back to once they do (IntendedDestinationTest enters)', function (string $route): void {
        $this->get(route($route, 'acme'))->assertRedirect(route('worker.home', 'acme'));

        expect(session('worker_destination'))->toBe(route($route, 'acme'));
    })->with(['worker.pending', 'worker.account']);

    it('lists in Pendientes what waits across the tools, with the frame of the bar', function (): void {
        workerSection('test.waits', fn (WorkerIdentity $person): WorkerSectionLink => new WorkerSectionLink('team', 'Mi equipo', 'Su equipo.', '/me/acme/team', 2));
        enteredAs($this->ana->id);

        $this->get(route('worker.pending', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('worker-access/pending')
            ->where('company', 'Acme')
            ->where('slug', 'acme')
            ->where('frame.sections.0.key', 'team')
            ->where('frame.pending', 2)
            ->where('frame.links.pendingUrl', route('worker.pending', 'acme'))
            ->etc());
    });

    it('lists the week to confirm and the agreement to sign, once each', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations', 'attendance'], CarbonImmutable::now(config('app.display_timezone')));
        WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-30']);
        enteredAs($this->ana->id);

        $this->get(route('worker.pending', 'acme'))->assertInertia(fn (Assert $page) => $page
            ->where('frame.sections', fn (Illuminate\Support\Collection $sections): bool => $sections->pluck('key')->all() === ['agreement', 'attendance'])
            ->where('frame.pending', 2)
            ->etc());
    });

    it('leaves «Mis marcas» out of Cuenta: it is the tab Mi semana', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations', 'attendance'], CarbonImmutable::now(config('app.display_timezone')));
        enteredAs($this->ana->id);

        $this->get(route('worker.account', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('worker-access/account')
            ->missing('weekUrl')
            ->where('frame.links.weekUrl', route('attendance.device.week.show', 'acme'))
            ->etc());
    });

    it('answers 404 for another company\'s address', function (string $route): void {
        enteredAs($this->ana->id);

        $this->get(route($route, 'nobody'))->assertNotFound();
    })->with(['worker.pending', 'worker.account']);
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
 * The company of the slug, the session (the person's state and the person); whether the person
 * has an onboarding file in progress (Mi ingreso, which reads the company only for one who has); then the
 * company again (its row and its tools) for each tool that asks whether it has the module: Telework, the agreement to sign, the week to confirm, Mi equipo, Mis
 * vacaciones (which also asks whether the company opened Vacaciones), Mis gastos (the person and whether their work center
 * has Gastos on), Mi puesto de pie, Política por confirmar, Avisos y
 * resultados de su centro, Nos dijeron / Haremos, Retroalimentación de mi equipo and Apoyo; whether the person is marked as
 * hiring manager (Contratación, which reads the company only for one who is); whether the company has a vacancy open for
 * its people (Vacantes internas, which reads the company only when it has); then the open invitations of the
 * person to a NOM-035 evaluation, to a climate or pulse survey and to a custom survey, and the complaints channel, which read
 * the company only when there is something to show; and three times more the company (its row and its tools) to know whether it
 * has Asistencia: whether the start is Marcar, for the person's day, and for the bar (Inicio is Marcar, and Mi semana is there).
 */
const WORKER_HOME_QUERIES = 44;

it('tells Cuenta whether the person already has a key in use, so it offers another device instead of a first key', function (string $case, bool $has): void {
    match ($case) {
        'none' => null,
        'in use' => WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]),
        'revoked' => WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr']),
        'of someone else' => WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->beto->id]),
    };
    enteredAs($this->ana->id, EntryVia::IssuedLink);

    $this->get(route('worker.account', 'acme'))->assertInertia(fn (Assert $page) => $page->where('hasKey', $has)->etc());
})->with([
    'no key' => ['none', false],
    'a key in use' => ['in use', true],
    'only a revoked key' => ['revoked', false],
    'a key of someone else' => ['of someone else', false],
]);

describe('the frame of the portal: its bar and what waits', function (): void {
    it('adds what waits in every tool, the count on «Pendientes»', function (): void {
        workerSection('test.a', fn (WorkerIdentity $person): WorkerSectionLink => new WorkerSectionLink('telework', 'A', 'a', '/me/acme/a', 1));
        workerSection('test.b', fn (WorkerIdentity $person): WorkerSectionLink => new WorkerSectionLink('team', 'B', 'b', '/me/acme/b'));
        workerSection('test.c', fn (WorkerIdentity $person): WorkerSectionLink => new WorkerSectionLink('vacations', 'C', 'c', '/me/acme/c', 2));
        workerSection('test.d', fn (WorkerIdentity $person): WorkerSectionLink => new WorkerSectionLink('seating', 'D', 'd', '/me/acme/d', 0));
        enteredAs($this->ana->id);

        $this->get(route('worker.home', 'acme'))->assertInertia(fn (Assert $page) => $page->where('frame.pending', 3)->etc());
    });

    it('takes Inicio and Mi semana to the registro de jornada where the company keeps one', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations', 'attendance'], CarbonImmutable::now(config('app.display_timezone')));
        enteredAs($this->ana->id);

        $this->get(route('worker.pending', 'acme'))->assertInertia(fn (Assert $page) => $page->where('frame.links', [
            'homeUrl' => route('attendance.device.punch.show', 'acme'),
            'weekUrl' => route('attendance.device.week.show', 'acme'),
            'pendingUrl' => route('worker.pending', 'acme'),
            'accountUrl' => route('worker.account', 'acme'),
        ])->etc());
    });

    it('has no Mi semana and keeps Inicio at the start for a company without it', function (): void {
        enteredAs($this->ana->id);

        $this->get(route('worker.home', 'acme'))->assertInertia(fn (Assert $page) => $page->where('frame.links', [
            'homeUrl' => route('worker.home', 'acme'),
            'weekUrl' => null,
            'pendingUrl' => route('worker.pending', 'acme'),
            'accountUrl' => route('worker.account', 'acme'),
        ])->etc());
    });

    it('gives the links of the bar with no person at all, for a phone that is only recognized', function (): void {
        expect(resolve(PortalFrame::class)->links())
            ->homeUrl->toBe(route('worker.home', 'acme'))
            ->weekUrl->toBeNull();
    });
});

describe('the device key of the app (plan B)', function (): void {
    it('gives Cuenta the slug and the addresses to register a key, with the proof step of the person', function (string $mode): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations', 'attendance'], CarbonImmutable::now(config('app.display_timezone')));
        $key = $mode === 'key' ? WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]) : null;
        $this->ana->forceFill(['email' => 'ana@acme.mx'])->save();
        enteredAs($this->ana->id, $key === null ? EntryVia::IssuedLink : EntryVia::Key, $key?->id);

        $this->get(route('worker.account', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('worker-access/account')
            ->where('slug', 'acme')
            ->where('deviceKey.optionsUrl', route('worker.device-key.options', 'acme'))
            ->where('deviceKey.storeUrl', route('worker.device-key.store', 'acme'))
            ->where('deviceKey.proof.mode', $mode)
            ->where('deviceKey.proof.optionsUrl', route('worker.proof.options', 'acme'))
            ->etc());
    })->with(['key', 'code']);

    it('offers no device key to a company without attendance: it only serves to mark', function (): void {
        enteredAs($this->ana->id);

        $this->get(route('worker.account', 'acme'))->assertInertia(fn (Assert $page) => $page->where('slug', 'acme')->where('deviceKey', null)->etc());
    });

    it('does not bring it to the entrance without a session, which names nobody', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));

        $this->get(route('worker.home', 'acme'))->assertInertia(fn (Assert $page) => $page->component('worker-access/enter')->missing('deviceKey')->missing('slug')->etc());
    });
});

describe('the day on the start', function (): void {
    beforeEach(function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations', 'attendance'], CarbonImmutable::now(config('app.display_timezone')));
    });

    /** The day WorkerDays tells of Ana, as JSON reads it (with the registro de jornada the start is Marcar, which tells its own). */
    function homeDay(): mixed
    {
        $day = resolve(WorkerDays::class)->of(new WorkerIdentity(test()->tenant->id, test()->ana->id, 'Acme', 'Ana López'));

        return $day === null ? null : ['center' => $day->center, 'marks' => $day->marks, 'next' => $day->next];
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

        expect(homeDay())->toBe(['center' => WorkCenter::query()->findOrFail($this->ana->work_center_id)->name, 'marks' => [['type' => 'start', 'time' => '06:00', 'at' => $start->marked_at->getTimestampMs(), 'evidence' => ['qr' => true, 'zone' => false, 'key' => false]]], 'next' => ['break_start', 'end']]);
    });

    it('gives the start the server clock, so the hours count with the server\'s time', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-11-25 15:00:00', 'UTC'));
        // Without the registro de jornada: with it, the start is Marcar, which gives its own clock.
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));
        enteredAs($this->ana->id);

        $this->get(route('worker.home', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('now', CarbonImmutable::parse('2026-11-25 15:00:00', 'UTC')->getTimestampMs())
            ->missing('weekUrl')
            ->missing('punchUrl')
            ->etc());
    });
});
