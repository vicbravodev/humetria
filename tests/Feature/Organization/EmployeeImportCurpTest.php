<?php

declare(strict_types=1);

use App\Modules\Organization\Actions\ImportEmployees;
use App\Modules\Organization\Actions\PlanEmployeeImport;
use App\Modules\Organization\Data\EmployeeImportPlan;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Support\EmployeeCsv;
use App\Modules\Organization\Support\ImportCurps;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Inertia\Support\SessionKey;

mutates(ImportCurps::class, PlanEmployeeImport::class, ImportEmployees::class, EmployeeImportPlan::class, EmployeeCsv::class);

/*
 * The «curp» column of the employees file (Disposiciones de la STPS, Cuarta III): it adds the CURP to whoever lacks it
 * and replaces a different one; an empty cell, or a file without the column, leaves the one on file.
 */
const CURP_HEADER = 'nombre,correo,genero,centro_de_trabajo,area,puesto,numero_de_empleado,curp';

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $this->owner = ownerOf($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Querétaro']);
});

/** @param  list<string>  $rows */
function curpCsv(array $rows, string $header = CURP_HEADER): UploadedFile
{
    return UploadedFile::fake()->createWithContent('empleados.csv', implode("\n", [$header, ...$rows])."\n");
}

function curpImportFlash(): array
{
    $flash = session(SessionKey::FLASH_DATA);

    return is_array($flash) && is_array($flash['import'] ?? null) ? $flash['import'] : [];
}

function curpPerson(Tenant $tenant, WorkCenter $center, string $number, ?string $curp = null): Employee
{
    $person = Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'employee_number' => $number, 'email' => null]);

    if ($curp !== null) {
        $person->forceFill(['curp' => $curp, 'curp_hash' => hash_hmac('sha256', $curp, config()->string('app.key'))])->save();
    }

    return $person;
}

function curpOf(string $number): ?string
{
    return Employee::query()->withoutGlobalScopes()->where('employee_number', $number)->sole()->curp;
}

it('offers the column in the template, with RENAPO\'s published example in one row', function (): void {
    $template = $this->actingAs($this->owner)->get(route('tenant.employees.import.template', $this->tenant))->assertOk()->getContent();
    $lines = explode("\n", (string) $template);

    expect($lines[0])->toEndWith(',jefe,curp')
        ->and($lines[1])->toEndWith(',HEGG560427MVZRRL04')
        ->and(substr_count((string) $template, 'HEGG560427MVZRRL04'))->toBe(1);
});

it('says in the preview how many people get a CURP and how many have theirs replaced, without storing anything', function (): void {
    curpPerson($this->tenant, $this->plant, 'A-1');
    curpPerson($this->tenant, $this->plant, 'A-2', 'GODE561231HDFRRN00');
    curpPerson($this->tenant, $this->plant, 'A-3', 'MAGA850704MNERRN06');

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => curpCsv([
            'Ana López,ana@acme.mx,Mujer,Planta Querétaro,Producción,Operadora,A-1,hegg560427mvzrrl04',
            'Beto Díaz,beto@acme.mx,Hombre,Planta Querétaro,Producción,Operador,A-2,PEXA010101XNLRRNA7',
            'Carla Ruiz,carla@acme.mx,Mujer,Planta Querétaro,Producción,Operadora,A-3,MAGA850704MNERRN06',
            'Dora Paz,dora@acme.mx,Mujer,Planta Querétaro,Producción,Operadora,A-4,',
        ])])
        ->assertSessionHasNoErrors();

    expect(curpImportFlash())->toMatchArray(['status' => 'ready', 'curp' => ['added' => 1, 'replaced' => 1]])
        ->and(json_encode(curpImportFlash(), JSON_THROW_ON_ERROR))->not->toContain('HEGG560427')->not->toContain('GODE561231')
        ->and(curpOf('A-1'))->toBeNull();
});

it('says nothing of the CURP when the file changes none', function (): void {
    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => curpCsv([
            'Ana López,ana@acme.mx,Mujer,Planta Querétaro,Producción,Operadora,A-1,',
        ])]);

    expect(curpImportFlash())->not->toHaveKey('curp');
});

it('rejects a CURP that is not one, one repeated in the file and one that is another person\'s of the company, but not the person\'s own', function (): void {
    curpPerson($this->tenant, $this->plant, 'A-9', 'GODE561231HDFRRN00');
    curpPerson($this->tenant, $this->plant, 'A-3', 'MAGA850704MNERRN06');
    $other = Tenant::factory()->create();
    curpPerson($other, WorkCenter::factory()->for($other)->create(), 'Z-1', 'PEXA010101XNLRRNA7');

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => curpCsv([
            'Ana López,ana@acme.mx,Mujer,Planta Querétaro,Producción,Operadora,A-1,HEGG560427MVZRRL05',
            'Beto Díaz,beto@acme.mx,Hombre,Planta Querétaro,Producción,Operador,A-2,HEGG560427MVZRRL04',
            'Carla Ruiz,carla@acme.mx,Mujer,Planta Querétaro,Producción,Operadora,A-3,MAGA850704MNERRN06',
            'Dora Paz,dora@acme.mx,Mujer,Planta Querétaro,Producción,Operadora,A-4,hegg560427mvzrrl04',
            'Eva Sol,eva@acme.mx,Mujer,Planta Querétaro,Producción,Operadora,A-5,GODE561231HDFRRN00',
            'Fer Gil,fer@acme.mx,Hombre,Planta Querétaro,Producción,Operador,A-6,PEXA010101XNLRRNA7',
        ])]);

    expect(curpImportFlash()['errors'])->toBe([
        ['row' => 2, 'messages' => ['La CURP no tiene un formato válido.']],
        ['row' => 5, 'messages' => ['La CURP se repite en la fila 3.']],
        ['row' => 6, 'messages' => ['Esa CURP ya es de otra persona de tu empresa.']],
    ]);
});

it('keeps each CURP of a confirmed file encrypted with its hash, and leaves the one on file for an empty cell or a file without the column', function (): void {
    Log::spy();
    curpPerson($this->tenant, $this->plant, 'A-2', 'GODE561231HDFRRN00');
    curpPerson($this->tenant, $this->plant, 'A-4', 'PEXA010101XNLRRNA7');

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => curpCsv([
            'Ana López,ana@acme.mx,Mujer,Planta Querétaro,Producción,Operadora,A-1,hegg560427mvzrrl04',
            'Beto Díaz,beto@acme.mx,Hombre,Planta Querétaro,Producción,Operador,A-2,MAGA850704MNERRN06',
            'Dora Paz,dora@acme.mx,Mujer,Planta Querétaro,Producción,Operadora,A-4,',
        ])])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $ana = Employee::query()->withoutGlobalScopes()->where('employee_number', 'A-1')->sole();

    expect($ana->curp)->toBe('HEGG560427MVZRRL04')
        ->and($ana->curp_hash)->toBe(hash_hmac('sha256', 'HEGG560427MVZRRL04', config()->string('app.key')))
        ->and(curpOf('A-2'))->toBe('MAGA850704MNERRN06')
        ->and(curpOf('A-4'))->toBe('PEXA010101XNLRRNA7');
    Log::shouldHaveReceived('info')->with('employees.imported', ['created' => 1, 'updated' => 2, 'curps' => 2])->once();

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => curpCsv([
            'Ana López,ana@acme.mx,Mujer,Planta Querétaro,Producción,Operadora,A-1',
        ], 'nombre,correo,genero,centro_de_trabajo,area,puesto,numero_de_empleado')])
        ->assertSessionHasNoErrors();

    expect(curpOf('A-1'))->toBe('HEGG560427MVZRRL04');
});
