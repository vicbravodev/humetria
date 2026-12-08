<?php

declare(strict_types=1);

use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\PunchWorkerSection;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Inertia\Testing\AssertableInertia as Assert;

mutates(PunchWorkerSection::class);

/*
 * The week to confirm in the person's start and in Pendientes (`/me/{slug}`): the newest of their weeks that waits for their
 * answer (the ones CloseDays opens and SendWeekToConfirm announces), at that week of «Mi semana», only for a company that uses
 * the registro de jornada (CUJ 9). Marcar itself is the Inicio of the bar, no longer an item.
 */
beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);
});

/** @return array<string, array<string, mixed>> The sections of the person's tools (their Pendientes: the start is Marcar), keyed by their key. */
function startSections(): array
{
    $sections = [];
    test()->get(route('worker.pending', 'acme'))->assertOk()->assertInertia(function (Assert $page) use (&$sections): void {
        $sections = collect($page->toArray()['props']['frame']['sections'])->keyBy('key')->all();
    });

    return $sections;
}

/** A week of Ana's, by its Monday, in the state given. */
function anaWeek(string $monday, string $state = 'pending'): void
{
    $factory = WeeklyConfirmation::factory();
    $factory = match ($state) {
        'confirmed' => $factory->confirmed(),
        'disputed' => $factory->disputed(),
        default => $factory,
    };
    $factory->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'week_start' => $monday]);
}

it('offers Marcar, counting nothing, while no week waits for the person\'s answer: the address of the bar\'s Inicio, which the web never lists', function (): void {
    agreementAccepted($this->ana->id);
    enteredAs($this->ana->id);

    expect(startSections()['attendance'])->toBe([
        'key' => 'attendance',
        'label' => 'Marcar',
        'description' => 'Su entrada y su salida',
        'href' => route('attendance.device.punch.show', 'acme'),
        'pending' => null,
    ]);
    // Marcar leaves out what leads to the Inicio (elsewhere()), Pendientes what counts nothing (splitSections()), and the
    // start of a company with the registro de jornada is Marcar itself: no page of the web shows this item.
    $this->get(route('worker.pending', 'acme'))->assertInertia(fn (Assert $page) => $page->where('frame.links.homeUrl', startSections()['attendance']['href'])->where('frame.pending', 0)->etc());
});

it('asks the person to confirm the week that waits, at that week of «Mi semana», with no credential', function (): void {
    anaWeek('2026-11-30');
    enteredAs($this->ana->id);

    expect(startSections()['attendance'])->toBe([
        'key' => 'attendance',
        'label' => 'Confirme su semana',
        'description' => 'Del 30 de noviembre al 6 de diciembre',
        'href' => route('attendance.device.week.show', ['acme', '2026-11-30']),
        'pending' => 1,
    ]);
});

it('counts every week that waits and opens the newest', function (): void {
    anaWeek('2026-11-16');
    anaWeek('2026-11-30');
    anaWeek('2026-11-23');
    enteredAs($this->ana->id);

    expect(startSections()['attendance'])
        ->href->toBe(route('attendance.device.week.show', ['acme', '2026-11-30']))
        ->description->toBe('Del 30 de noviembre al 6 de diciembre')
        ->pending->toBe(3);
});

it('does not count a week already answered, nor the weeks of someone else or of another company', function (): void {
    anaWeek('2026-11-16', 'confirmed');
    anaWeek('2026-11-23', 'disputed');
    $beto = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $beto->id, 'week_start' => '2026-11-30']);
    $other = Tenant::factory()->create();
    WeeklyConfirmation::factory()->create(['tenant_id' => $other->id, 'week_start' => '2026-11-30']);
    workIn($this->tenant);
    enteredAs($this->ana->id);

    expect(startSections()['attendance'])->label->toBe('Marcar')->pending->toBeNull();
});

it('offers nothing of marking to a company without the registro de jornada', function (): void {
    anaWeek('2026-11-30');
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));
    enteredAs($this->ana->id);

    expect(startSections())->not->toHaveKey('attendance');
});

/** A mark of Ana on Tuesday 1 December, in the week that is over. */
function markedLastWeek(object $test): void
{
    AttendanceMark::factory()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id, 'work_center_id' => $test->plant->id, 'marked_at' => CarbonImmutable::parse('2026-12-01 15:00:00', 'UTC')]);
}

describe('the week that waits for the person', function (): void {
    beforeEach(function (): void {
        // Wednesday 9 December: the week of Monday 30 November is over.
        $this->travelTo(CarbonImmutable::parse('2026-12-09 18:00:00', 'UTC'));
        $this->plant = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Mexico_City']);
        $this->ana->update(['work_center_id' => $this->plant->id]);
    });

    it('counts the last week the person marked and has not answered', function (?Closure $answer): void {
        markedLastWeek($this);
        $answer?->__invoke($this);
        enteredAs($this->ana->id);

        expect(startSections()['attendance']['pending'])->toBe(1);
    })->with([
        'without an answer' => [null],
        'answer still pending' => [fn (object $test) => WeeklyConfirmation::factory()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id, 'week_start' => '2026-11-30'])],
    ]);

    it('counts nothing once the week is confirmed or disputed', function (string $state): void {
        markedLastWeek($this);
        WeeklyConfirmation::factory()->{$state}()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-30']);
        enteredAs($this->ana->id);

        expect(startSections()['attendance']['pending'])->toBeNull();
    })->with(['confirmed', 'disputed']);

    it('counts nothing for a week without marks, nor for the week still running', function (): void {
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'marked_at' => CarbonImmutable::parse('2026-12-08 15:00:00', 'UTC')]);
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'marked_at' => CarbonImmutable::parse('2026-11-24 15:00:00', 'UTC')]);
        enteredAs($this->ana->id);

        expect(startSections()['attendance']['pending'])->toBeNull();
    });

    it('reads the week in the zone of the center: a Sunday night mark there is last week', function (): void {
        // Sunday 6 December, 23:30 in Mexico City, is Monday in UTC.
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'marked_at' => CarbonImmutable::parse('2026-12-07 05:30:00', 'UTC')]);
        enteredAs($this->ana->id);

        expect(startSections()['attendance']['pending'])->toBe(1);
    });

    it('does not count another person\'s week', function (): void {
        $other = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $other->id, 'work_center_id' => $this->plant->id, 'marked_at' => CarbonImmutable::parse('2026-12-01 15:00:00', 'UTC')]);
        enteredAs($this->ana->id);

        expect(startSections()['attendance']['pending'])->toBeNull();
    });
});
