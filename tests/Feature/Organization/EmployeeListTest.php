<?php

declare(strict_types=1);

use App\Modules\Organization\Actions\CountEmployees;
use App\Modules\Organization\Actions\ListEmployees;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Http\Controllers\EmployeeController;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Inertia\Testing\AssertableInertia as Assert;

mutates(EmployeeController::class, ListEmployees::class, CountEmployees::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $this->owner = ownerOf($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->office = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas']);
    $this->production = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Producción']);
    $this->sales = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ventas']);
});

function employeeIn(Tenant $tenant, WorkCenter $workCenter, Area $area, array $attributes = []): Employee
{
    return Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $workCenter->id, 'area_id' => $area->id, ...$attributes]);
}

it('lives at /admin/{slug}/employees', function (): void {
    expect(route('tenant.employees.index', ['tenant' => 'acme'], absolute: false))->toBe('/admin/acme/employees');
});

it('lists the active employees by name, with their center and area', function (): void {
    employeeIn($this->tenant, $this->plant, $this->production, ['name' => 'Zoe Ruiz']);
    $ana = employeeIn($this->tenant, $this->office, $this->sales, ['name' => 'Ana López', 'email' => 'ana@acme.mx', 'mobile' => '+525512345678', 'gender' => Gender::Female, 'job_title' => 'Vendedora', 'employee_number' => 'A-1']);
    employeeIn($this->tenant, $this->plant, $this->production, ['name' => 'Baja Dada'])->update(['deactivated_at' => now()]);
    Employee::factory()->create(['name' => 'De Otra Empresa']);

    $this->actingAs($this->owner)
        ->get(route('tenant.employees.index', $this->tenant))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organization/employees')
            ->where('employees.total', 2)
            ->where('employees.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === ['Ana López', 'Zoe Ruiz'])
            ->where('employees.data.0', [
                'id' => $ana->id, 'name' => 'Ana López', 'email' => 'ana@acme.mx', 'mobile' => '+525512345678',
                'gender' => 'female', 'gender_label' => 'Mujer', 'work_center_id' => $this->office->id, 'work_center' => 'Oficinas',
                'area' => 'Ventas', 'job_title' => 'Vendedora', 'employee_number' => 'A-1', 'deactivated_on' => null, 'deactivation_reason' => null,
                'job_category' => '', 'job_level' => '', 'hired_on' => null, 'staff_group' => '', 'state' => '',
                'seniority_on' => null, 'manager' => null, 'direct_reports' => 0, 'curp_tail' => null,
            ])
            ->where('filters', ['q' => '', 'work_center' => null, 'area' => null, 'status' => 'active', 'without_email' => false, 'without_curp' => false])
            // Work centers and areas are searched on the server as they are chosen, never sent whole.
            ->missing('workCenters')
            ->missing('areas')
            ->where('genders', [['value' => 'female', 'label' => 'Mujer'], ['value' => 'male', 'label' => 'Hombre'], ['value' => 'other', 'label' => 'Otro']]));
});

it('searches by name, email or employee number, ignoring case and accents', function (string $q, array $names): void {
    employeeIn($this->tenant, $this->plant, $this->production, ['name' => 'Ana López', 'email' => 'ana@acme.mx', 'employee_number' => 'N-77']);
    employeeIn($this->tenant, $this->plant, $this->production, ['name' => 'Beto Díaz', 'email' => 'beto@otro.mx']);

    $this->actingAs($this->owner)
        ->get(route('tenant.employees.index', ['tenant' => $this->tenant, 'q' => $q]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('employees.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === $names)
            ->where('filters.q', trim($q)));
})->with([
    'name' => ['LÓPEZ', ['Ana López']],
    'email' => [' acme.mx ', ['Ana López']],
    'number' => ['n-77', ['Ana López']],
    'accents' => ['diaz', ['Beto Díaz']],
    'nothing' => ['zzz', []],
    'a wildcard is literal' => ['%', []],
]);

it('filters by work center, area and status, together', function (): void {
    employeeIn($this->tenant, $this->plant, $this->production, ['name' => 'Planta Producción']);
    employeeIn($this->tenant, $this->plant, $this->sales, ['name' => 'Planta Ventas']);
    employeeIn($this->tenant, $this->office, $this->production, ['name' => 'Oficina Producción']);
    employeeIn($this->tenant, $this->plant, $this->production, ['name' => 'Planta Baja', 'deactivated_at' => now()]);

    $names = fn (array $query): array => collect($this->actingAs($this->owner)
        ->get(route('tenant.employees.index', ['tenant' => $this->tenant, ...$query]))
        ->viewData('page')['props']['employees']['data'])->pluck('name')->all();

    expect($names(['work_center' => $this->plant->id]))->toBe(['Planta Producción', 'Planta Ventas'])
        ->and($names(['work_center' => $this->plant->id, 'area' => $this->production->id]))->toBe(['Planta Producción'])
        ->and($names(['status' => 'inactive']))->toBe(['Planta Baja'])
        ->and($names(['area' => 'not-a-uuid', 'work_center' => 'x', 'status' => 'nope']))->toBe(['Oficina Producción', 'Planta Producción', 'Planta Ventas']);

    $this->actingAs($this->owner)
        ->get(route('tenant.employees.index', ['tenant' => $this->tenant, 'work_center' => $this->plant->id, 'area' => $this->production->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.work_center', ['value' => $this->plant->id, 'label' => 'Planta Norte'])
            ->where('filters.area', ['value' => $this->production->id, 'label' => 'Producción']));
});

it('counts the active and deactivated people, the active ones without email and the centers they work in', function (): void {
    employeeIn($this->tenant, $this->plant, $this->production, ['email' => 'a@acme.mx']);
    employeeIn($this->tenant, $this->plant, $this->sales, ['email' => null, 'mobile' => '+525512345678']);
    employeeIn($this->tenant, $this->office, $this->sales, ['email' => 'c@acme.mx']);
    employeeIn($this->tenant, $this->office, $this->sales, ['email' => null, 'mobile' => '+525587654321', 'deactivated_at' => now()]);
    Employee::factory()->create(['email' => null, 'mobile' => '+525511112222']);

    // The counts are of the whole company: the filters narrow the list, never the tabs or the sentence above it.
    $this->actingAs($this->owner)
        ->get(route('tenant.employees.index', ['tenant' => $this->tenant, 'work_center' => $this->plant->id, 'status' => 'inactive']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts', ['active' => 3, 'inactive' => 1, 'without_email' => 1, 'without_curp' => 3, 'work_centers' => 2]));
});

it('counts nothing in a company without employees', function (): void {
    $this->actingAs($this->owner)
        ->get(route('tenant.employees.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts', ['active' => 0, 'inactive' => 0, 'without_email' => 0, 'without_curp' => 0, 'work_centers' => 0]));
});

it('lists only the people without email when asked, since the surveys go out by email', function (): void {
    employeeIn($this->tenant, $this->plant, $this->production, ['name' => 'Con Correo', 'email' => 'a@acme.mx']);
    employeeIn($this->tenant, $this->plant, $this->production, ['name' => 'Sin Correo', 'email' => null, 'mobile' => '+525512345678']);
    employeeIn($this->tenant, $this->plant, $this->production, ['name' => 'Baja Sin Correo', 'email' => null, 'mobile' => '+525587654321', 'deactivated_at' => now()]);

    $this->actingAs($this->owner)
        ->get(route('tenant.employees.index', ['tenant' => $this->tenant, 'without_email' => '1']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('employees.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === ['Sin Correo'])
            ->where('filters.without_email', true));

    $this->actingAs($this->owner)
        ->get(route('tenant.employees.index', ['tenant' => $this->tenant, 'without_email' => 'nope']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('employees.total', 2)
            ->where('filters.without_email', false));
});

it('pages 25 at a time', function (): void {
    foreach (range(1, 26) as $i) {
        employeeIn($this->tenant, $this->plant, $this->production, ['name' => sprintf('Persona %02d', $i)]);
    }

    $this->actingAs($this->owner)
        ->get(route('tenant.employees.index', ['tenant' => $this->tenant, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->has('employees.data', 1)->where('employees.data.0.name', 'Persona 26'));
});

it('lists the page with a fixed number of queries', function (): void {
    foreach (range(1, 10) as $i) {
        employeeIn($this->tenant, $i % 2 === 0 ? $this->plant : $this->office, $i % 3 === 0 ? $this->sales : $this->production);
    }
    $owner = $this->owner->fresh();

    // Superadmin check, company, membership, role, permission cache (2), the user's permissions and roles there, work
    // centers, the company's plan limit (one), the company's counts, count, page, the page's areas, the requests by link that
    // wait (the button to them), the user's first companies with their count, and the centers and people that size the
    // company for the day its CURP is due, with its time zone (3): none per row.
    $this->expectsDatabaseQueryCount(21);

    $this->actingAs($owner)->get(route('tenant.employees.index', $this->tenant))->assertOk();
});

it('tells the header how many requests by link wait for review, for its button to them', function (): void {
    $link = SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    SignupRequest::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $link->id]);
    SignupRequest::factory()->rejected()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $link->id]);

    $this->actingAs($this->owner)->get(route('tenant.employees.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page->where('signup_waiting', 2));
});

it('is for those who manage the organization, never a viewer', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(route('tenant.employees.index', $this->tenant))->assertOk();
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(route('tenant.employees.index', $this->tenant))->assertForbidden();
});

it('answers 404 outside the company', function (): void {
    $this->actingAs(ownerOf(Tenant::factory()->create()))->get(route('tenant.employees.index', $this->tenant))->assertNotFound();
});

it('finds a person by their words in any order, and by their mobile with or without spaces', function (string $q, array $names): void {
    employeeIn($this->tenant, $this->plant, $this->production, ['name' => 'Juan Pérez', 'email' => 'jp@acme.mx', 'mobile' => '+525512345678', 'employee_number' => 'N-1']);
    employeeIn($this->tenant, $this->plant, $this->production, ['name' => 'Juan Gómez', 'email' => 'jg@acme.mx', 'mobile' => '+525598765432', 'employee_number' => 'N-2']);

    $this->actingAs($this->owner)
        ->get(route('tenant.employees.index', ['tenant' => $this->tenant, 'q' => $q]))
        ->assertInertia(fn (Assert $page) => $page->where('employees.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === $names));
})->with([
    'words in another order' => ['perez juan', ['Juan Pérez']],
    'every word must match' => ['juan lopez', []],
    'one word for both' => ['  JUAN ', ['Juan Gómez', 'Juan Pérez']],
    'accents' => ['Pérez', ['Juan Pérez']],
    'mobile with spaces' => ['55 1234 5678', ['Juan Pérez']],
    'mobile without spaces' => ['5512345678', ['Juan Pérez']],
    'mobile with its +52' => ['+52 55 1234 5678', ['Juan Pérez']],
    'mobile with the old 1 of mobiles' => ['+52 1 55 1234 5678', ['Juan Pérez']],
    'mobile with the old 044' => ['044 55 1234 5678', ['Juan Pérez']],
    'a piece of the mobile, four digits at least' => ['2345', ['Juan Pérez']],
    'too few digits are not a mobile' => ['123', []],
    'only spaces filters nothing' => ['   ', ['Juan Gómez', 'Juan Pérez']],
    'wildcards are literal in a word' => ['ju_n', []],
    'a very long search does not break' => [str_repeat('juan ', 40), ['Juan Gómez', 'Juan Pérez']],
]);

it('says in the list of people who left why, in words', function (): void {
    Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beto Luna', 'deactivation_reason' => 'resignation']);
    Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'name' => 'Carla Paz', 'deactivation_reason' => null]);

    $this->actingAs($this->owner)
        ->get(route('tenant.employees.index', [$this->tenant, 'status' => 'inactive']))
        ->assertInertia(fn (Assert $page) => $page->where('employees.data', fn ($rows): bool => collect($rows)->pluck('deactivation_reason', 'name')->all() === ['Beto Luna' => 'Renuncia', 'Carla Paz' => null]));
});
