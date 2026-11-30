<?php

declare(strict_types=1);

use App\Modules\Organization\Actions\ImportEmployees;
use App\Modules\Organization\Actions\PlanEmployeeImport;
use App\Modules\Organization\Data\EmployeeImportPlan;
use App\Modules\Organization\Events\EmployeeMoved;
use App\Modules\Organization\Events\EmployeeReactivated;
use App\Modules\Organization\Http\Controllers\EmployeeImportController;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyLimits;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantLimit;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Inertia\Support\SessionKey;

mutates(PlanEmployeeImport::class, EmployeeImportPlan::class, ImportEmployees::class, EmployeeImportController::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $this->owner = ownerOf($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Querétaro']);
    $this->luis = Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'employee_number' => 'L-1', 'name' => 'Luis Mora']);
});

/** @param  list<string>  $rows */
function inactiveCsv(array $rows): UploadedFile
{
    return UploadedFile::fake()->createWithContent('empleados.csv', implode("\n", ['nombre,correo,celular,genero,centro_de_trabajo,area,puesto,numero_de_empleado', ...$rows])."\n");
}

function inactiveFlash(): array
{
    $flash = session(SessionKey::FLASH_DATA);

    return is_array($flash) && is_array($flash['import'] ?? null) ? $flash['import'] : [];
}

function seatsUsedBy(Tenant $tenant): int
{
    return TenantLimit::query()->where('tenant_id', $tenant->id)->where('resource', 'seats')->firstOrFail()->used;
}

const LUIS_ROW = 'Luis Mora,luis@acme.mx,,Hombre,Planta Querétaro,Producción,Operador,L-1';

it('names, in the preview, who the file finds dadas de baja, apart from the warnings', function (): void {
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'employee_number' => 'A-1', 'name' => 'Ana López']);

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => inactiveCsv([
            'Ana López,ana@acme.mx,,Mujer,Planta Querétaro,Producción,Operadora,A-1',
            LUIS_ROW,
        ])])
        ->assertRedirect();

    expect(inactiveFlash()['status'])->toBe('ready')
        ->and(inactiveFlash()['inactive'])->toBe([['row' => 3, 'id' => $this->luis->id, 'name' => 'Luis Mora']])
        ->and(inactiveFlash())->not->toHaveKey('warnings');
});

it('names nobody when everyone the file finds is active, or when the file has errors', function (): void {
    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => inactiveCsv(['Ana López,ana@acme.mx,,Mujer,Planta Querétaro,Producción,Operadora,A-1'])]);

    expect(inactiveFlash())->not->toHaveKey('inactive');

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => inactiveCsv([LUIS_ROW, 'Sin género,x@acme.mx,,,Planta Querétaro,Producción,Operador,X-1'])]);

    expect(inactiveFlash()['status'])->toBe('invalid')
        ->and(inactiveFlash())->not->toHaveKey('inactive');
});

it('updates a person dada de baja without bringing them back nor moving them, unless HR says so', function (): void {
    $office = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas']);
    Event::fake([EmployeeMoved::class, EmployeeReactivated::class]);

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => inactiveCsv(['Luis Mora,luis@acme.mx,,Hombre,Oficinas,Producción,Supervisor,L-1'])])
        ->assertRedirect(route('tenant.employees.index', $this->tenant));

    $luis = $this->luis->fresh();
    expect($luis?->job_title)->toBe('Supervisor')
        ->and($luis?->work_center_id)->toBe($office->id)
        ->and($luis?->deactivated_at)->not->toBeNull();
    Event::assertNotDispatched(EmployeeMoved::class);
    Event::assertNotDispatched(EmployeeReactivated::class);
});

it('brings back, as it imports, those HR marks among the people dadas de baja: they take a seat each', function (): void {
    resolve(CompanyLimits::class)->sync($this->tenant->id, ['seats' => 5]);
    Event::fake([EmployeeReactivated::class]);

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'reactivate' => [$this->luis->id], 'file' => inactiveCsv([
            LUIS_ROW,
            'Ana López,ana@acme.mx,,Mujer,Planta Querétaro,Producción,Operadora,A-1',
        ])])
        ->assertRedirect(route('tenant.employees.index', $this->tenant))
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Se importaron 2 empleados: 1 nuevo y 1 actualizado. 1 reactivado.']]);

    expect($this->luis->fresh()?->deactivated_at)->toBeNull()
        ->and(seatsUsedBy($this->tenant))->toBe(2);
    Event::assertDispatched(fn (EmployeeReactivated $event): bool => $event->employeeId === $this->luis->id && $event->workCenterId === $this->plant->id);
});

it('never brings back someone the file does not name, nor someone of another company, whatever the request says', function (): void {
    $other = Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $foreign = Employee::factory()->deactivated()->create();

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'reactivate' => [$other->id, $foreign->id, 'no-es-un-id'], 'file' => inactiveCsv([LUIS_ROW])])
        ->assertRedirect(route('tenant.employees.index', $this->tenant));

    expect($other->fresh()?->deactivated_at)->not->toBeNull()
        ->and(Employee::query()->withoutGlobalScopes()->find($foreign->id)?->deactivated_at)->not->toBeNull()
        ->and($this->luis->fresh()?->deactivated_at)->not->toBeNull();
});

it('imports nothing when the people it adds and brings back do not fit in the seats left', function (): void {
    resolve(CompanyLimits::class)->sync($this->tenant->id, ['seats' => 1]);

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'reactivate' => [$this->luis->id], 'file' => inactiveCsv([
            LUIS_ROW,
            'Ana López,ana@acme.mx,,Mujer,Planta Querétaro,Producción,Operadora,A-1',
        ])])
        ->assertSessionHasErrors('file');

    expect($this->luis->fresh()?->deactivated_at)->not->toBeNull()
        ->and(Employee::query()->where('employee_number', 'A-1')->exists())->toBeFalse()
        ->and(seatsUsedBy($this->tenant))->toBe(0);
});
