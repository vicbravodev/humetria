<?php

declare(strict_types=1);

use App\Modules\Organization\Actions\ImportEmployees;
use App\Modules\Organization\Http\Controllers\EmployeeImportController;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Organization\Support\EmployeeCsv;
use App\Modules\Organization\Support\ImportChanges;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

mutates(EmployeeImportController::class, ImportEmployees::class, EmployeeCsv::class, ImportChanges::class);

const CSV_HEADER = 'nombre,correo,celular,genero,centro_de_trabajo,area,puesto,numero_de_empleado';

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $this->owner = ownerOf($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Querétaro']);
});

/** @param  list<string>  $rows */
function csvFile(array $rows, string $header = CSV_HEADER): UploadedFile
{
    return UploadedFile::fake()->createWithContent('empleados.csv', implode("\n", [$header, ...$rows])."\n");
}

function storedEmployees(): array
{
    return Employee::query()->withoutGlobalScopes()->orderBy('name')->pluck('name')->all();
}

function importFlash(): array
{
    $flash = session(SessionKey::FLASH_DATA);

    return is_array($flash) && is_array($flash['import'] ?? null) ? $flash['import'] : [];
}

it('lives at /admin/{slug}/employees/import', function (): void {
    expect(route('tenant.employees.import.create', ['tenant' => 'acme'], absolute: false))->toBe('/admin/acme/employees/import')
        ->and(route('tenant.employees.import.store', ['tenant' => 'acme'], absolute: false))->toBe('/admin/acme/employees/import')
        ->and(route('tenant.employees.import.template', ['tenant' => 'acme'], absolute: false))->toBe('/admin/acme/employees/import/template');
});

it('shows the import page, saying whether the company has work centers to name', function (): void {
    $this->actingAs($this->owner)
        ->get(route('tenant.employees.import.create', $this->tenant))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organization/employee-import')
            ->where('maxRows', 2000)
            ->where('hasWorkCenters', true)
            ->missing('workCenters'));
});

it('offers a template that Excel opens with its accents', function (): void {
    $response = $this->actingAs($this->owner)->get(route('tenant.employees.import.template', $this->tenant))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($response->headers->get('Content-Disposition'))->toContain('plantilla-empleados.csv')
        ->and($response->getContent())->toStartWith("\u{FEFF}".CSV_HEADER.",categoria,nivel,fecha_de_ingreso,grupo,estado,jefe,curp\n")
        ->and($response->getContent())->toContain('Planta Querétaro');
});

it('previews a valid file without storing anything', function (): void {
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'email' => 'beto@acme.mx']);

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => csvFile([
            'Ana López,ana@acme.mx,55 1234 5678,Mujer,Planta Querétaro,Producción,Operadora,A-1',
            'Beto Díaz,BETO@acme.mx,,hombre,planta queretaro,Almacén,Almacenista,',
        ])])
        ->assertRedirect();

    // Beto is the one who changes: his row says it (the details of what changes are covered below).
    expect(array_column(importFlash()['changes'], 'name'))->toBe(['Beto Díaz'])
        ->and(Illuminate\Support\Arr::except(importFlash(), 'changes'))->toBe(['status' => 'ready', 'rows' => 2, 'created' => 1, 'updated' => 1, 'errors' => []])
        ->and(Employee::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(Area::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('imports a valid file once confirmed: adds new people and updates those it finds by number or email', function (): void {
    $byNumber = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'employee_number' => 'a-1', 'job_title' => 'Viejo']);
    $byEmail = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'email' => 'beto@acme.mx']);
    Log::spy();

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => csvFile([
            'Ana López,ana@acme.mx,5512345678,Mujer,Planta Querétaro,Producción,Operadora,A-1',
            'Beto Díaz,beto@acme.mx,,Hombre,Planta Querétaro,producción,Almacenista,',
            'Carla Ruiz,,5587654321,Otro,Planta Querétaro,Ventas,Vendedora,C-3',
        ])])
        ->assertRedirect(route('tenant.employees.index', $this->tenant))
        ->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Se importaron 3 empleados: 1 nuevo y 2 actualizados.']]);

    workIn($this->tenant);

    expect($byNumber->fresh()?->only(['name', 'job_title', 'email']))->toBe(['name' => 'Ana López', 'job_title' => 'Operadora', 'email' => 'ana@acme.mx'])
        ->and($byEmail->fresh()?->name)->toBe('Beto Díaz')
        ->and(Employee::query()->where('employee_number', 'C-3')->sole()->mobile)->toBe('+525587654321')
        // "Producción" and "producción" are one area, created once.
        ->and(Area::query()->whereRaw('lower(name) in (?, ?)', ['producción', 'ventas'])->orderBy('name')->pluck('name')->all())->toBe(['Producción', 'Ventas']);

    Log::shouldHaveReceived('info')->with('employees.imported', ['created' => 1, 'updated' => 2]);
});

it('announces who the file moves to another work center, as moving them by hand does', function (): void {
    $office = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas']);
    $moved = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'employee_number' => 'A-1']);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'employee_number' => 'B-2']);
    Illuminate\Support\Facades\Event::fake([App\Modules\Organization\Events\EmployeeMoved::class]);

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => csvFile([
            'Ana López,ana@acme.mx,,Mujer,Oficinas,Ventas,Vendedora,A-1',
            'Beto Díaz,beto@acme.mx,,Hombre,Planta Querétaro,Almacén,Almacenista,B-2',
        ])])
        ->assertRedirect(route('tenant.employees.index', $this->tenant));

    Illuminate\Support\Facades\Event::assertDispatchedTimes(App\Modules\Organization\Events\EmployeeMoved::class, 1);
    Illuminate\Support\Facades\Event::assertDispatched(fn (App\Modules\Organization\Events\EmployeeMoved $event): bool => $event->employeeId === $moved->id
        && $event->fromWorkCenterId === $this->plant->id
        && $event->toWorkCenterId === $office->id
        && $event->tenantId === $this->tenant->id);
});

it('reads a mobile of 10 digits as Mexican, and takes one with +52 or of another country with its +', function (): void {
    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => csvFile([
            'Ana López,,55 1234 5678,Mujer,Planta Querétaro,Producción,Operadora,A-1',
            'Beto Díaz,,+52 1 442 123 4567,Hombre,Planta Querétaro,Producción,Operador,B-2',
            'Carla Ruiz,,+1 415 555 2671,Mujer,Planta Querétaro,Producción,Operadora,C-3',
        ])])
        ->assertRedirect(route('tenant.employees.index', $this->tenant));

    expect(Employee::query()->withoutGlobalScopes()->orderBy('employee_number')->pluck('mobile')->all())
        ->toBe(['+525512345678', '+524421234567', '+14155552671']);
});

it('says which mobile of the file is no phone number', function (): void {
    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => csvFile([
            'Ana López,,12 3456 7890,Mujer,Planta Querétaro,Producción,Operadora,A-1',
        ])])
        ->assertRedirect();

    expect(importFlash()['errors'])->toBe([['row' => 2, 'messages' => ['Revisa el celular: no es un número válido para el país elegido.']]])
        ->and(storedEmployees())->toBe([]);
});

it('reports every row with a problem and imports nothing, even when confirmed', function (): void {
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'email' => 'tomado@acme.mx', 'employee_number' => 'T-1']);

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => csvFile([
            'Ana López,ana@acme.mx,,Mujer,Planta Querétaro,Producción,Operadora,',
            'Sin Contacto,,,Mujer,Planta Querétaro,Producción,Operadora,',
            'Mal Correo,correo,,Mujer,Planta Querétaro,Producción,Operadora,',
            'Centro Raro,raro@acme.mx,,Mujer,Planta Marte,Producción,Operadora,',
            'Género Raro,genero@acme.mx,,X,Planta Querétaro,Producción,Operadora,',
            'Ana Repetida,ANA@acme.mx,,Mujer,Planta Querétaro,Producción,Operadora,',
            'Correo Tomado,tomado@acme.mx,,Mujer,Planta Querétaro,Producción,Operadora,N-9',
        ])])
        ->assertRedirect();

    expect(importFlash())->toBe(['status' => 'invalid', 'rows' => 7, 'created' => 0, 'updated' => 0, 'errors' => [
        ['row' => 3, 'messages' => ['Escribe un correo o un celular.']],
        ['row' => 4, 'messages' => ['El campo correo electrónico debe ser un correo electrónico válido.']],
        ['row' => 5, 'messages' => ['No hay un centro de trabajo «Planta Marte».']],
        ['row' => 6, 'messages' => ['El género debe ser Mujer, Hombre u Otro.']],
        ['row' => 7, 'messages' => ['El correo se repite en la fila 2.']],
        ['row' => 8, 'messages' => ['Ya hay un empleado con este correo.']],
    ]])->and(storedEmployees())->toHaveCount(1);
});

it('rejects a file it cannot read as a whole', function (string $content, string $message): void {
    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => UploadedFile::fake()->createWithContent('e.csv', $content)])
        ->assertSessionHasErrors(['file' => $message]);
})->with([
    'missing column' => ["nombre,correo,celular,genero,area,puesto\nAna,a@a.mx,,Mujer,X,Y\n", 'Falta la columna «centro_de_trabajo». Usa la plantilla.'],
    'no rows' => [CSV_HEADER."\n\n", 'El archivo no tiene empleados.'],
    'too many rows' => [CSV_HEADER."\n".str_repeat("Ana,a@a.mx,,Mujer,Planta Querétaro,X,Y,\n", 2001), 'El archivo tiene más de 2,000 empleados. Divídelo en varios.'],
]);

it('accepts a file saved by Excel: semicolons, Windows encoding and a byte order mark', function (): void {
    $content = mb_convert_encoding(str_replace(',', ';', CSV_HEADER)."\r\nJosé Núñez;jose@acme.mx;;Hombre;Planta Querétaro;Producción;Operador;\r\n", 'Windows-1252', 'UTF-8');

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => UploadedFile::fake()->createWithContent('e.csv', "\xEF\xBB\xBF".$content)])
        ->assertSessionHasNoErrors();

    expect(storedEmployees())->toBe(['José Núñez']);
});

it('requires a CSV file of at most 1 MB', function (): void {
    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => UploadedFile::fake()->create('e.pdf', 10, 'application/pdf')])
        ->assertSessionHasErrors('file');

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => UploadedFile::fake()->create('e.csv', 1025, 'text/csv')])
        ->assertSessionHasErrors('file');
});

it('never matches another company\'s work centers or employees', function (): void {
    WorkCenter::factory()->create(['name' => 'Planta Ajena']);
    $foreign = Employee::factory()->create(['email' => 'ana@acme.mx', 'name' => 'Ajena']);

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => csvFile([
            'Ana López,ana@acme.mx,,Mujer,Planta Querétaro,Producción,Operadora,',
        ])])
        ->assertRedirect(route('tenant.employees.index', $this->tenant));

    expect(Employee::query()->withoutGlobalScopes()->findOrFail($foreign->id)->name)->toBe('Ajena')
        ->and(Employee::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->sole()->name)->toBe('Ana López');

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => csvFile(['Beto,beto@acme.mx,,Hombre,Planta Ajena,X,Y,'])]);

    expect(importFlash()['errors'])->toBe([['row' => 2, 'messages' => ['No hay un centro de trabajo «Planta Ajena».']]]);
});

it('is for those who manage the organization', function (): void {
    $viewer = memberOf($this->tenant, TenantRole::Viewer);

    $this->actingAs($viewer)->get(route('tenant.employees.import.create', $this->tenant))->assertForbidden();
    $this->actingAs($viewer)->get(route('tenant.employees.import.template', $this->tenant))->assertForbidden();
    $this->actingAs($viewer)->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => csvFile(['Ana,ana@acme.mx,,Mujer,Planta Querétaro,X,Y,'])])->assertForbidden();

    expect(storedEmployees())->toBe([]);
});

it('refuses an «M» in the gender column as ambiguous, saying what to write, and imports nothing', function (string $text): void {
    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => csvFile([
            'Ana López,ana@acme.mx,,Mujer,Planta Querétaro,Producción,Operadora,',
            "Beto Díaz,beto@acme.mx,,{$text},Planta Querétaro,Producción,Operadora,",
        ])])
        ->assertRedirect();

    expect(importFlash()['errors'])->toBe([['row' => 3, 'messages' => ['«M» puede ser Masculino o Mujer: escribe Hombre o Mujer (o H / F).']]])
        ->and(storedEmployees())->toBe([]);
})->with(['M', 'm']);

it('still reads F, H, Mujer and Masculino', function (string $text): void {
    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'file' => csvFile(["Ana López,ana@acme.mx,,{$text},Planta Querétaro,Producción,Operadora,"])])
        ->assertSessionHasNoErrors();

    expect(storedEmployees())->toBe(['Ana López']);
})->with(['F', 'H', 'Mujer', 'Masculino']);

it('says, for each person who is updated, what changes with its before and after, and leaves out the columns the file does not carry', function (): void {
    $area = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Producción']);
    Employee::factory()->create([
        'tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López', 'email' => 'ana@acme.mx', 'mobile' => '+525511111111',
        'gender' => 'female', 'area_id' => $area->id, 'job_title' => 'Operadora', 'employee_number' => 'A-1', 'hired_on' => '2020-01-01',
    ]);
    $same = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Beto Díaz', 'email' => 'beto@acme.mx', 'mobile' => null, 'gender' => 'male', 'area_id' => $area->id, 'job_title' => 'Operador', 'employee_number' => 'B-2']);

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => csvFile([
            'Ana López,ana@acme.mx,5522222222,Mujer,Planta Querétaro,Almacén,Operadora,A-1',
            'Beto Díaz,beto@acme.mx,,Hombre,planta queretaro,producción,Operador,B-2',
            'Carla Ruiz,carla@acme.mx,,Mujer,Planta Querétaro,Ventas,Vendedora,C-3',
        ])])
        ->assertRedirect();

    expect(importFlash()['changes'])->toBe([[
        'row' => 2, 'name' => 'Ana López', 'changes' => [
            ['label' => 'Celular', 'before' => '55 1111 1111', 'after' => '55 2222 2222'],
            ['label' => 'Área', 'before' => 'Producción', 'after' => 'Almacén'],
        ],
    ]])->and($same->refresh()->job_title)->toBe('Operador');
});

it('still says what changes when the file carries the manager column', function (): void {
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Alma Torres', 'email' => 'alma@acme.mx', 'gender' => 'female', 'job_title' => 'Operador', 'employee_number' => 'A-1']);

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => csvFile(['Alma Torres,alma@acme.mx,,Mujer,Planta Querétaro,Producción,Operador Senior,A-1,'], CSV_HEADER.',jefe')])
        ->assertRedirect();

    expect(importFlash()['changes'][0]['changes'])->toContain(['label' => 'Puesto', 'before' => 'Operador', 'after' => 'Operador Senior']);
});

it('shows the pay scale in what changes: category, level, hire date and group, before and after', function (): void {
    $before = JobGrade::factory()->create(['tenant_id' => $this->tenant->id, 'category' => 'Operador', 'level' => 'A']);
    Employee::factory()->create([
        'tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López', 'email' => 'ana@acme.mx', 'mobile' => null, 'gender' => 'female', 'job_title' => 'Operadora', 'area_id' => Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Producción'])->id,
        'employee_number' => 'A-1', 'job_grade_id' => $before->id, 'hired_on' => '2020-01-01', 'staff_group' => 'unionized',
    ]);

    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => csvFile(
            ['Ana López,ana@acme.mx,,Mujer,Planta Querétaro,Producción,Operadora,A-1,Supervisor,B,2021-06-15,Confianza'],
            CSV_HEADER.',categoria,nivel,fecha_de_ingreso,grupo',
        )])
        ->assertRedirect();

    expect(importFlash()['changes'][0]['changes'])->toBe([
        ['label' => 'Categoría', 'before' => 'Operador', 'after' => 'Supervisor'],
        ['label' => 'Nivel', 'before' => 'A', 'after' => 'B'],
        ['label' => 'Fecha de ingreso', 'before' => '2020-01-01', 'after' => '2021-06-15'],
        ['label' => 'Grupo', 'before' => 'Sindicalizado', 'after' => 'Confianza'],
    ]);
});

it('warns, without blocking, about a row with a category but no staff group: it would be left out of the compensation cost', function (): void {
    $this->actingAs($this->owner)
        ->post(route('tenant.employees.import.store', $this->tenant), ['file' => csvFile(
            [
                'Ana López,ana@acme.mx,,Mujer,Planta Querétaro,Producción,Operadora,A-1,Operador,A,2021-06-15,Confianza',
                'Beto Díaz,beto@acme.mx,,Hombre,Planta Querétaro,Producción,Operador,B-2,Operador,A,2021-06-15,',
                'Carla Ruiz,carla@acme.mx,,Mujer,Planta Querétaro,Producción,Vendedora,C-3,,,,',
            ],
            CSV_HEADER.',categoria,nivel,fecha_de_ingreso,grupo',
        )])
        ->assertRedirect();

    expect(importFlash()['errors'])->toBe([])
        ->and(importFlash()['status'])->toBe('ready')
        ->and(importFlash()['warnings'])->toBe([['row' => 3, 'messages' => ['Tiene categoría pero no grupo: sin grupo (sindicalizado o de confianza) no entra en el costo de Compensación.']]]);
});

describe('the work center a card sends the import from', function (): void {
    it('is offered as the default center of the page, only when it is one of the company\'s active centers', function (): void {
        $archived = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Vieja', 'archived_at' => now()]);
        $foreign = WorkCenter::factory()->create(['name' => 'Planta Ajena']);

        $props = fn (string $center) => $this->actingAs($this->owner)
            ->get(route('tenant.employees.import.create', [$this->tenant, 'center' => $center]))->assertOk();

        $props($this->plant->id)->assertInertia(fn (Assert $page) => $page->where('defaultCenter', ['id' => $this->plant->id, 'name' => 'Planta Querétaro']));
        $props($archived->id)->assertInertia(fn (Assert $page) => $page->where('defaultCenter', null));
        $props($foreign->id)->assertInertia(fn (Assert $page) => $page->where('defaultCenter', null));
        $props('no-es-un-id')->assertInertia(fn (Assert $page) => $page->where('defaultCenter', null));

        $this->actingAs($this->owner)->get(route('tenant.employees.import.create', $this->tenant))
            ->assertInertia(fn (Assert $page) => $page->where('defaultCenter', null));
    });

    it('takes the rows without a center, and only those', function (): void {
        $other = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Bodega']);

        $this->actingAs($this->owner)
            ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'center' => $this->plant->id, 'file' => csvFile([
                'Ana López,ana@acme.mx,,Mujer,,Producción,Operadora,',
                'Beto Díaz,beto@acme.mx,,Hombre,Bodega,Almacén,Almacenista,',
            ])])
            ->assertRedirect(route('tenant.employees.index', $this->tenant));

        expect(Employee::query()->withoutGlobalScopes()->where('name', 'Ana López')->sole()->work_center_id)->toBe($this->plant->id)
            ->and(Employee::query()->withoutGlobalScopes()->where('name', 'Beto Díaz')->sole()->work_center_id)->toBe($other->id);
    });

    it('does not take a center of another company: the row stays without one', function (): void {
        $foreign = WorkCenter::factory()->create(['name' => 'Planta Ajena']);

        $this->actingAs($this->owner)
            ->post(route('tenant.employees.import.store', $this->tenant), ['confirm' => '1', 'center' => $foreign->id, 'file' => csvFile(['Ana López,ana@acme.mx,,Mujer,,Producción,Operadora,'])]);

        expect(importFlash()['errors'])->toBe([['row' => 2, 'messages' => ['El campo centro de trabajo es obligatorio.']]])
            ->and(storedEmployees())->toBe([]);
    });
});
