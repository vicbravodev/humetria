<?php

declare(strict_types=1);

use App\Modules\Organization\Contracts\Hires;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\NewHireData;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Events\EmployeeCreated;
use App\Modules\Organization\Events\EmployeeMoved;
use App\Modules\Organization\Events\EmployeePositionChanged;
use App\Modules\Organization\Events\EmployeeReactivated;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Organization\Support\ActionHires;
use App\Modules\Tenancy\Contracts\CompanyLimits;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantLimit;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

mutates(ActionHires::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->office = WorkCenter::factory()->for($this->tenant)->create();
    $this->hires = resolve(Hires::class);
});

/** Gives the company `$seats` seats, all of them free. */
function hireSeats(int $seats): void
{
    resolve(CompanyLimits::class)->sync(test()->tenant->id, ['seats' => $seats]);
    resolve(CompanyLimits::class)->reconcile();
}

function hireSeatsUsed(): int
{
    return TenantLimit::query()->where('tenant_id', test()->tenant->id)->where('resource', 'seats')->firstOrFail()->used;
}

function newHire(array $changes = []): NewHireData
{
    return new NewHireData(...[
        'name' => 'Ana López', 'email' => 'ana@acme.mx', 'mobile' => '+525512345678', 'workCenterId' => test()->plant->id,
        'area' => 'Producción', 'jobTitle' => 'Operadora', 'jobCategory' => 'Operativo', 'jobLevel' => 'A',
        'hiredOn' => CarbonImmutable::parse('2026-12-01'), 'managerId' => null, 'gender' => 'female',
        ...$changes,
    ]);
}

it('hire creates the employee, reserves a seat and fires EmployeeCreated with the center', function (): void {
    Event::fake([EmployeeCreated::class]);
    hireSeats(5);

    $outcome = $this->hires->hire(newHire());

    $ana = Employee::query()->where('email', 'ana@acme.mx')->sole();
    expect($outcome->status)->toBe('hired')
        ->and($outcome->employeeId)->toBe($ana->id)
        ->and($ana->only(['name', 'mobile', 'work_center_id', 'job_title']))->toBe(['name' => 'Ana López', 'mobile' => '+525512345678', 'work_center_id' => $this->plant->id, 'job_title' => 'Operadora'])
        ->and($ana->hired_on?->toDateString())->toBe('2026-12-01')
        ->and($ana->area_id)->toBe(Area::query()->where('name', 'Producción')->sole()->id)
        ->and($ana->job_grade_id)->toBe(JobGrade::query()->where('category', 'Operativo')->where('level', 'A')->sole()->id)
        ->and(hireSeatsUsed())->toBe(1);
    Event::assertDispatched(EmployeeCreated::class, fn (EmployeeCreated $event): bool => $event->employeeId === $ana->id && $event->workCenterId === $this->plant->id);
});

it('stores the email lowercase', function (): void {
    $outcome = $this->hires->hire(newHire(['email' => ' Ana@ACME.mx ']));

    expect(Employee::query()->findOrFail($outcome->employeeId)->email)->toBe('ana@acme.mx');
});

it('records the gender RH gives, so the Roster places the person from day one; the staff group stays null', function (): void {
    $outcome = $this->hires->hire(newHire(['gender' => 'male']));

    $ana = Employee::query()->findOrFail($outcome->employeeId);
    expect($ana->gender)->toBe(Gender::Male)
        ->and($ana->staff_group)->toBeNull()
        ->and(resolve(Roster::class)->find($ana->id)?->id)->toBe($ana->id);
});

it('refuses a gender it does not know, on gender, and creates nothing', function (): void {
    expect(fn () => $this->hires->hire(newHire(['gender' => 'mujer'])))
        ->toThrow(fn (ValidationException $error) => expect($error->errors())->toHaveKey('gender'));
    expect(Employee::query()->where('email', 'ana@acme.mx')->exists())->toBeFalse();
});

it('offers the genders the company records, with their labels', function (): void {
    expect(NewHireData::genders())->toBe(['female' => 'Mujer', 'male' => 'Hombre', 'other' => 'Otro']);
});

it('a rehire keeps the gender the person already has and fills it only when they had none', function (?string $before, string $after): void {
    $ana = Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'email' => 'ana@acme.mx', 'gender' => $before]);

    $this->hires->hire(newHire(['gender' => 'other']));

    expect($ana->refresh()->gender?->value)->toBe($after);
})->with([
    'had one' => ['male', 'male'],
    'had none' => [null, 'other'],
]);

it('puts the new person under the manager given', function (): void {
    $boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

    $outcome = $this->hires->hire(newHire(['managerId' => $boss->id]));

    expect(Employee::query()->findOrFail($outcome->employeeId)->manager_id)->toBe($boss->id);
});

it('rejects a manager who no longer works here or is of another company', function (string $who): void {
    $manager = match ($who) {
        'inactive' => Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id]),
        default => Employee::factory()->create(),
    };

    expect(fn () => $this->hires->hire(newHire(['managerId' => $manager->id])))
        ->toThrow(fn (ValidationException $error) => expect($error->errors())->toHaveKey('managerId'));
    expect(Employee::query()->where('email', 'ana@acme.mx')->exists())->toBeFalse();
})->with(['inactive', 'other company']);

it('returns no_seats when the plan is full and creates nothing', function (): void {
    Event::fake([EmployeeCreated::class]);
    hireSeats(0);

    $outcome = $this->hires->hire(newHire());

    expect($outcome->status)->toBe('no_seats')
        ->and($outcome->employeeId)->toBeNull()
        ->and(Employee::query()->where('email', 'ana@acme.mx')->exists())->toBeFalse()
        ->and(Area::query()->where('name', 'Producción')->exists())->toBeFalse();
    Event::assertNotDispatched(EmployeeCreated::class);
});

it('returns email_taken with the existing id when that employee is active, case-insensitive', function (): void {
    $ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'ana@acme.mx', 'job_title' => 'Analista']);

    $outcome = $this->hires->hire(newHire(['email' => 'ANA@Acme.MX']));

    expect($outcome->status)->toBe('email_taken')
        ->and($outcome->employeeId)->toBe($ana->id)
        ->and($ana->refresh()->job_title)->toBe('Analista')
        ->and(Employee::query()->count())->toBe(1);
});

it('returns email_taken when someone with the same email is added while the hire is under way', function (): void {
    $rival = null;
    // Right after the hire looks the email up, another request adds a person with it.
    DB::listen(function (QueryExecuted $query) use (&$rival): void {
        if ($rival === null && str_starts_with($query->sql, 'select') && str_contains($query->sql, '"employees"') && in_array('ana@acme.mx', $query->bindings, true)) {
            $rival = false;
            $rival = Employee::factory()->create(['tenant_id' => test()->tenant->id, 'email' => 'ana@acme.mx']);
        }
    });

    $outcome = $this->hires->hire(newHire());

    expect($rival)->toBeInstanceOf(Employee::class)
        ->and($outcome->status)->toBe('email_taken')
        ->and($outcome->employeeId)->toBe($rival->id)
        ->and(Employee::query()->count())->toBe(1);
});

it('does not count a person of another company with the same email', function (): void {
    Employee::factory()->create(['email' => 'ana@acme.mx']);

    expect($this->hires->hire(newHire())->status)->toBe('hired');
});

it('rehires an inactive employee with the same email: reactivated, new position, seat reserved, EmployeeReactivated fired', function (): void {
    Event::fake([EmployeeReactivated::class, EmployeeCreated::class]);
    $ana = Employee::factory()->deactivated()->create([
        'tenant_id' => $this->tenant->id, 'email' => 'ana@acme.mx', 'work_center_id' => $this->office->id, 'job_title' => 'Analista',
        'hired_on' => '2020-01-15', 'seniority_on' => '2019-06-01',
    ]);
    hireSeats(5);

    $outcome = $this->hires->hire(newHire(['email' => 'Ana@acme.mx']));

    $ana->refresh();
    expect($outcome->status)->toBe('rehired')
        ->and($outcome->employeeId)->toBe($ana->id)
        ->and($ana->deactivated_at)->toBeNull()
        ->and($ana->only(['work_center_id', 'job_title']))->toBe(['work_center_id' => $this->plant->id, 'job_title' => 'Operadora'])
        ->and($ana->area_id)->toBe(Area::query()->where('name', 'Producción')->sole()->id)
        ->and($ana->job_grade_id)->toBe(JobGrade::query()->where('category', 'Operativo')->where('level', 'A')->sole()->id)
        ->and($ana->hired_on?->toDateString())->toBe('2026-12-01')
        ->and($ana->seniority_on?->toDateString())->toBe('2019-06-01')
        ->and(hireSeatsUsed())->toBe(1)
        ->and(Employee::query()->count())->toBe(1);
    Event::assertDispatched(EmployeeReactivated::class, fn (EmployeeReactivated $event): bool => $event->employeeId === $ana->id && $event->workCenterId === $this->plant->id);
    Event::assertNotDispatched(EmployeeCreated::class);
});

it('rehires someone who had no work center and asks them to acknowledge the policies of the new one', function (): void {
    Event::fake([EmployeeReactivated::class]);
    $ana = Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'email' => 'ana@acme.mx', 'work_center_id' => null]);

    expect($this->hires->hire(newHire())->status)->toBe('rehired');

    Event::assertDispatched(EmployeeReactivated::class, fn (EmployeeReactivated $event): bool => $event->employeeId === $ana->id && $event->workCenterId === $this->plant->id);
});

it('logs the rehire with the ids and the new hire date, without name or email', function (): void {
    $ana = Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'email' => 'ana@acme.mx']);
    Log::spy();

    $this->hires->hire(newHire());

    Log::shouldHaveReceived('info', ['employee.rehired', ['employee_id' => $ana->id, 'hired_on' => '2026-12-01']])->once();
});

it('logs no rehire when the plan is full', function (): void {
    Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'email' => 'ana@acme.mx']);
    hireSeats(0);
    Log::spy();

    $this->hires->hire(newHire());

    Log::shouldNotHaveReceived('info', ['employee.rehired', Mockery::any()]);
});

it('a rehire without a manager leaves the person under nobody', function (): void {
    $old = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $ana = Employee::factory()->deactivated()->reportingTo($old)->create(['email' => 'ana@acme.mx']);

    $this->hires->hire(newHire());

    expect($ana->refresh()->manager_id)->toBeNull();
});

it('puts the rehired person under the manager given', function (): void {
    $ana = Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'email' => 'ana@acme.mx']);
    $boss = Employee::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->hires->hire(newHire(['managerId' => $boss->id]));

    expect($ana->refresh()->manager_id)->toBe($boss->id);
});

it('rejects as manager of a rehired person someone who reports to them', function (): void {
    $ana = Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'email' => 'ana@acme.mx']);
    $report = Employee::factory()->reportingTo($ana)->create();

    expect(fn () => $this->hires->hire(newHire(['managerId' => $report->id])))
        ->toThrow(fn (ValidationException $error) => expect($error->errors())->toHaveKey('managerId'));
    expect($ana->refresh()->deactivated_at)->not->toBeNull();
});

it('returns no_seats on a rehire when the plan is full and changes nothing', function (): void {
    Event::fake([EmployeeReactivated::class, EmployeePositionChanged::class, EmployeeMoved::class]);
    $ana = Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'email' => 'ana@acme.mx', 'work_center_id' => $this->office->id, 'job_title' => 'Analista']);
    hireSeats(0);

    $outcome = $this->hires->hire(newHire());

    $ana->refresh();
    expect($outcome->status)->toBe('no_seats')
        ->and($outcome->employeeId)->toBeNull()
        ->and($ana->deactivated_at)->not->toBeNull()
        ->and($ana->only(['work_center_id', 'job_title']))->toBe(['work_center_id' => $this->office->id, 'job_title' => 'Analista']);
    Event::assertNotDispatched(EmployeeReactivated::class);
    Event::assertNotDispatched(EmployeePositionChanged::class);
    Event::assertNotDispatched(EmployeeMoved::class);
});

it('an inactive work center is rejected', function (): void {
    $archived = WorkCenter::factory()->for($this->tenant)->archived()->create();

    expect(fn () => $this->hires->hire(newHire(['workCenterId' => $archived->id])))
        ->toThrow(fn (ValidationException $error) => expect($error->errors())->toHaveKey('workCenterId'));
    expect(Employee::query()->where('email', 'ana@acme.mx')->exists())->toBeFalse();
});

it('rejects a work center id that is not a uuid', function (): void {
    expect(fn () => $this->hires->hire(newHire(['workCenterId' => 'planta'])))
        ->toThrow(fn (ValidationException $error) => expect($error->errors())->toHaveKey('workCenterId'));
});

it('rehires the very person it names, whatever email the hire brings: someone who left with only a mobile', function (): void {
    $manager = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $ana = Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'email' => null, 'mobile' => '+525511112222', 'job_title' => 'Analista']);
    hireSeats(5);
    Log::spy();

    $outcome = $this->hires->hire(newHire(['email' => 'ana.personal@example.com', 'rehireEmployeeId' => $ana->id, 'managerId' => $manager->id]));

    $ana->refresh();
    expect($outcome->status)->toBe('rehired')
        ->and($outcome->employeeId)->toBe($ana->id)
        ->and($ana->deactivated_at)->toBeNull()
        ->and($ana->job_title)->toBe('Operadora')
        ->and($ana->hired_on?->toDateString())->toBe('2026-12-01')
        ->and($ana->manager_id)->toBe($manager->id)
        ->and(Employee::query()->count())->toBe(2)
        ->and(hireSeatsUsed())->toBe(2);
    Log::shouldHaveReceived('info', ['employee.rehired', ['employee_id' => $ana->id, 'hired_on' => '2026-12-01']])->once();
});

it('does not rehire by id someone who still works here, nor someone of another company, and changes nothing', function (): void {
    $active = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'job_title' => 'Analista']);
    $other = Employee::factory()->deactivated()->create(['tenant_id' => Tenant::factory()->create()->id, 'job_title' => 'Analista']);

    $working = $this->hires->hire(newHire(['rehireEmployeeId' => $active->id]));
    $foreign = $this->hires->hire(newHire(['rehireEmployeeId' => $other->id]));

    expect([$working->status, $working->employeeId])->toBe(['already_employed', $active->id])
        ->and([$foreign->status, $foreign->employeeId])->toBe(['unknown_employee', null])
        ->and($active->refresh()->job_title)->toBe('Analista')
        ->and(Employee::query()->withoutGlobalScopes()->whereKey($other->id)->value('job_title'))->toBe('Analista')
        ->and(Employee::query()->where('email', 'ana@acme.mx')->exists())->toBeFalse();
});
