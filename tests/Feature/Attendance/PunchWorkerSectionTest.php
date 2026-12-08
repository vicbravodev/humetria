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
 * «Marcar» in the person's start (`/me/{slug}`): it goes to the screen of Marcar of the company (`/a/{slug}`), which carries no
 * credential (each mark asks for its own signature), and only for a company that uses the registro de jornada (CUJ 9).
 */
beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);
});

/** @return array<string, array<string, mixed>> The sections of the person's start, keyed by their key. */
function startSections(): array
{
    $sections = [];
    test()->get(route('worker.home', 'acme'))->assertOk()->assertInertia(function (Assert $page) use (&$sections): void {
        $sections = collect($page->toArray()['props']['sections'])->keyBy('key')->all();
    });

    return $sections;
}

it('offers «Marcar» to a person of a company with the registro de jornada, at the screen of Marcar, with no credential', function (): void {
    enteredAs($this->ana->id);

    expect(startSections()['attendance'])->toBe([
        'key' => 'attendance',
        'label' => 'Marcar',
        'description' => 'Su entrada y su salida',
        'href' => route('attendance.device.punch.show', 'acme'),
        'pending' => null,
    ]);
});

it('offers nothing of marking to a company without the registro de jornada', function (): void {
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
