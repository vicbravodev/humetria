<?php

declare(strict_types=1);

use App\Modules\Organization\Actions\ImportEmployees;
use App\Modules\Organization\Actions\UpdateEmployee;
use App\Modules\Organization\Contracts\Hires;
use App\Modules\Organization\Data\NewHireData;
use App\Modules\Organization\Events\EmployeeStartDateChanged;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Support\ActionHires;
use App\Modules\Organization\Support\Placement;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;

mutates(Placement::class, UpdateEmployee::class, ImportEmployees::class, ActionHires::class);

/*
 * Whatever writes a person's hire date (`hired_on`) or recognized seniority (`seniority_on`) says so, once committed, when the
 * date really changes: Leave recomputes the periods it granted from them. Not when the person is added, nor when it stays the same.
 */

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $area = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Producción']);
    $this->ana = Employee::factory()->create([
        'tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'area_id' => $area->id, 'email' => 'ana@acme.mx',
        'employee_number' => 'A-1', 'hired_on' => '2020-01-15', 'seniority_on' => '2019-06-01',
    ]);
    $this->owner = ownerOf($this->tenant);
    Event::fake([EmployeeStartDateChanged::class]);
});

/** The employee form as it is, changing only what is given. */
function startDateForm(Employee $employee, array $changes = []): array
{
    return [
        'name' => $employee->name, 'email' => $employee->email, 'mobile' => $employee->mobile, 'gender' => $employee->gender->value,
        'work_center_id' => $employee->work_center_id, 'area' => 'Producción', 'job_title' => $employee->job_title,
        'employee_number' => $employee->employee_number, 'hired_on' => '2020-01-15', 'seniority_on' => '2019-06-01',
        ...$changes,
    ];
}

function startDateCsv(string $hiredOn): UploadedFile
{
    return UploadedFile::fake()->createWithContent('empleados.csv', "nombre,correo,celular,genero,centro_de_trabajo,area,puesto,numero_de_empleado,fecha_de_ingreso\nAna López,ana@acme.mx,,Mujer,Planta Norte,Producción,Operadora,A-1,{$hiredOn}\n");
}

it('is said once committed, with the company and the person', function (): void {
    expect(new EmployeeStartDateChanged('t', 'e'))->toBeInstanceOf(ShouldDispatchAfterCommit::class);
});

it('is said when the form changes the hire date or the recognized seniority', function (array $changes): void {
    $this->actingAs($this->owner)->put(route('tenant.employees.update', [$this->tenant, $this->ana->id]), startDateForm($this->ana, $changes))->assertRedirect();

    Event::assertDispatchedTimes(EmployeeStartDateChanged::class, 1);
    Event::assertDispatched(EmployeeStartDateChanged::class, fn (EmployeeStartDateChanged $event): bool => $event->tenantId === $this->tenant->id && $event->employeeId === $this->ana->id);
})->with([
    'hire date' => [['hired_on' => '2021-03-01']],
    'seniority' => [['seniority_on' => '2018-01-01']],
]);

it('is not said when the form keeps both dates and changes something else', function (): void {
    $this->actingAs($this->owner)->put(route('tenant.employees.update', [$this->tenant, $this->ana->id]), startDateForm($this->ana, ['job_title' => 'Supervisora']))->assertRedirect();

    expect($this->ana->fresh()?->job_title)->toBe('Supervisora');
    Event::assertNotDispatched(EmployeeStartDateChanged::class);
});

it('is not said when a person is added', function (): void {
    $this->actingAs($this->owner)->post(route('tenant.employees.store', $this->tenant), startDateForm($this->ana, ['email' => 'beto@acme.mx', 'employee_number' => 'B-2', 'name' => 'Beto Díaz']))->assertRedirect();

    expect(Employee::query()->where('employee_number', 'B-2')->exists())->toBeTrue();
    Event::assertNotDispatched(EmployeeStartDateChanged::class);
});

it('is said when the import changes the hire date, and not when it keeps it or adds someone', function (): void {
    $this->actingAs($this->owner)->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => startDateCsv('2020-01-15')])->assertRedirect();
    Event::assertNotDispatched(EmployeeStartDateChanged::class);

    $this->actingAs($this->owner)->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => startDateCsv('2021-03-01')])->assertRedirect();

    expect($this->ana->fresh()?->hired_on?->toDateString())->toBe('2021-03-01');
    Event::assertDispatchedTimes(EmployeeStartDateChanged::class, 1);
    Event::assertDispatched(EmployeeStartDateChanged::class, fn (EmployeeStartDateChanged $event): bool => $event->employeeId === $this->ana->id);
});

it('is said when someone who left is hired again with another date, and not with the same one', function (string $hiredOn, int $times): void {
    workIn($this->tenant);
    $this->ana->update(['deactivated_at' => now(), 'terminated_on' => now()->toDateString()]);

    $outcome = resolve(Hires::class)->hire(new NewHireData(
        name: 'Ana López', email: 'ana@acme.mx', mobile: null, workCenterId: $this->plant->id, area: 'Producción', jobTitle: 'Operadora',
        jobCategory: null, jobLevel: null, hiredOn: CarbonImmutable::parse($hiredOn), managerId: null, gender: 'female',
    ));

    expect($outcome->status)->toBe('rehired');
    Event::assertDispatchedTimes(EmployeeStartDateChanged::class, $times);
})->with([
    'another date' => ['2026-12-01', 1],
    'the same date' => ['2020-01-15', 0],
]);
