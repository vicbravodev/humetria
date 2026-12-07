<?php

declare(strict_types=1);

use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\PunchWorkerSection;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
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

it('offers nothing of the attendance while no week waits for the person\'s answer', function (): void {
    enteredAs($this->ana->id);

    expect(startSections())->not->toHaveKey('attendance');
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

    expect(startSections())->not->toHaveKey('attendance');
});

it('offers nothing of marking to a company without the registro de jornada', function (): void {
    anaWeek('2026-11-30');
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));
    enteredAs($this->ana->id);

    expect(startSections())->not->toHaveKey('attendance');
});
