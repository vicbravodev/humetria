<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Pest\Browser\Api\AwaitableWebpage;

require_once __DIR__.'/form-sheet-helpers.php';

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

/** Signs in the owner of Acme with two work centers, two areas and, unless told otherwise, three employees (one without email). */
function acmeWithEmployees(bool $employees = true): Tenant
{
    signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $office = WorkCenter::factory()->for($tenant)->create(['name' => 'Oficinas']);
    $production = Area::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Producción']);
    $sales = Area::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ventas']);

    if ($employees) {
        Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'area_id' => $production->id, 'name' => 'Ana López', 'email' => 'ana@acme.mx', 'mobile' => '+525512345678']);
        Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $office->id, 'area_id' => $sales->id, 'name' => 'Beto Díaz', 'email' => 'beto@acme.mx']);
        Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'area_id' => $sales->id, 'name' => 'Carla Ruiz', 'email' => null, 'mobile' => '+525587654321']);
    }

    return $tenant;
}

it('invites a company without employees to add or upload them', function (bool $dark, bool $mobile): void {
    acmeWithEmployees(employees: false);

    visitPage('organization/employees', '/admin/acme/employees', $dark, $mobile)
        ->assertSee('Aún no hay empleados')
        ->assertSee('Cargar CSV');
})->with($looks);

it('lists the employees with their contact, center and area', function (bool $dark, bool $mobile): void {
    acmeWithEmployees();

    visitPage('organization/employees', '/admin/acme/employees', $dark, $mobile)
        ->assertSee('3 personas activas en 2 centros de trabajo.')
        ->assertSee('Ana López')
        ->assertSee('ana@acme.mx')
        ->assertSee('55 8765 4321')
        ->assertSee('Planta Norte')
        ->assertSee('1 persona no tiene correo');
})->with($looks);

it('opens the requests by link from the header, with how many wait', function (bool $dark, bool $mobile): void {
    acmeWithEmployees();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $link = SignupLink::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->value('id')]);
    SignupRequest::factory()->count(3)->create(['tenant_id' => $tenant->id, 'signup_link_id' => $link->id]);

    visitPage('organization/employees', '/admin/acme/employees', $dark, $mobile)
        ->assertSee('Enlaces de alta')
        ->assertSee('Solicitudes de alta')
        ->assertSee('3')
        ->click('a[href="/admin/acme/employees/signup-requests"]')
        ->assertPathIs('/admin/acme/employees/signup-requests');
})->with($looks);

it('fits the search, the filters and the status tabs inside the page at every width', function (): void {
    acmeWithEmployees();
    $page = visitPage('organization/employees', '/admin/acme/employees');

    foreach ([375, 768, 1024, 1280, 1440] as $width) {
        resizeTo($page, $width)->assertScript(spilledOut(), '');
    }
});

// Decision of the owner (decisiones.md, «Acabado fino y movimiento»): the chip of the tab glides, even within the same page.
it('glides the chip of the status tabs to the tab chosen, and the list changes in place', function (): void {
    acmeWithEmployees();

    visit('/admin/acme/employees')
        ->assertScript("() => document.querySelector('nav[aria-label=\"Estado de las personas\"] [aria-current] [data-chip=\"tab\"]') !== null", true)
        ->assertScript(<<<'JS'
            async () => {
                const tabs = 'nav[aria-label="Estado de las personas"]';
                [...document.querySelectorAll(`${tabs} a`)].find((tab) => tab.textContent.includes('Bajas')).click();
                const moves = [];
                const start = performance.now();
                while (performance.now() - start < 3000) {
                    await new Promise((resolve) => requestAnimationFrame(resolve));
                    const chip = document.querySelector(`${tabs} [aria-current] [data-chip="tab"]`);
                    if (chip?.closest('a').textContent.includes('Bajas')) {
                        moves.push(chip.style.transform);
                        if (moves.length > 1 && ['', 'none'].includes(chip.style.transform)) break;
                    }
                }
                return moves.some((transform) => !['', 'none'].includes(transform));
            }
            JS, true)
        ->assertQueryStringHas('status', 'inactive');
});

it('shows only the people the survey email cannot reach, and everyone again', function (): void {
    acmeWithEmployees();

    visit('/admin/acme/employees')
        ->click('Ver quién es')
        ->assertQueryStringHas('without_email', '1')
        ->assertSee('Carla Ruiz')
        ->assertDontSee('Ana López')
        ->click('Ver a todas')
        ->assertSee('Ana López')
        ->assertNoJavaScriptErrors();
});

it('searches as the person types, once they pause', function (): void {
    acmeWithEmployees();

    visit('/admin/acme/employees')
        ->type('[aria-label="Buscar por nombre, correo o número"]', 'beto')
        ->assertDontSee('Ana López')
        ->assertSee('Beto Díaz')
        ->assertQueryStringHas('q', 'beto')
        ->assertNoJavaScriptErrors();
});

it('filters by work center and says when nobody matches', function (): void {
    acmeWithEmployees();

    visit('/admin/acme/employees')
        ->click('#filter-work-center')
        ->type('[role="combobox"][aria-controls="filter-work-center-options"]', 'oficinas')
        ->assertSeeIn('#filter-work-center-options', 'Oficinas')
        ->keys('[role="combobox"][aria-controls="filter-work-center-options"]', 'Enter')
        ->assertSee('Beto Díaz')
        ->assertDontSee('Ana López')
        ->type('[aria-label="Buscar por nombre, correo o número"]', 'zzz')
        ->assertSee('Ningún empleado coincide')
        ->assertNoJavaScriptErrors();
});

it('adds an employee, creating their area as it is typed', function (): void {
    acmeWithEmployees(employees: false);

    visit('/admin/acme/employees')
        ->click('Dar de alta')
        ->type('name', 'Diego Luna')
        ->type('#employee-mobile', '5587654321')
        ->click('#employee-work_center_id')
        ->type('[role="combobox"][aria-controls="employee-work_center_id-options"]', 'planta')
        ->assertSeeIn('#employee-work_center_id-options', 'Planta')
        ->keys('[role="combobox"][aria-controls="employee-work_center_id-options"]', 'Enter')
        ->click('#employee-area')
        ->type('[role="combobox"][aria-controls="employee-area-options"]', 'Logística')
        ->assertSee('Agregar «Logística»')
        ->keys('[role="combobox"][aria-controls="employee-area-options"]', 'Enter')
        ->type('job_title', 'Chofer')
        ->click('Hombre')
        ->click('[data-slot="sheet-content"] button[type="submit"]')
        ->assertSee('Empleado dado de alta.')
        ->assertSee('Diego Luna')
        ->assertSee('Logística')
        ->assertNoJavaScriptErrors();

    expect(Employee::query()->withoutGlobalScopes()->where('name', 'Diego Luna')->sole()->mobile)->toBe('+525587654321');
});

it('sets the direct manager of an employee from their panel', function (): void {
    acmeWithEmployees();

    visit('/admin/acme/employees')
        ->click('[aria-label="Acciones de Ana López"]')->click('Editar')
        ->assertSee('Déjalo vacío si nadie está por encima.')
        ->assertSee('Antigüedad reconocida')
        ->click('#employee-manager_id')
        ->type('[role="combobox"][aria-controls="employee-manager_id-options"]', 'carla')
        ->assertSeeIn('#employee-manager_id-options', 'Carla Ruiz')
        ->keys('[role="combobox"][aria-controls="employee-manager_id-options"]', 'Enter')
        ->click('[data-slot="sheet-content"] button[type="submit"]')
        ->assertSee('Empleado actualizado.')
        ->assertSee('Reporta a Carla Ruiz')
        ->assertNoJavaScriptErrors();
});

it('opens the employee form in the side panel, the whole width of a phone', function (bool $mobile): void {
    acmeWithEmployees();
    $page = $mobile ? visit('/admin/acme/employees')->on()->mobile() : visit('/admin/acme/employees');

    assertFormSheet($page->assertNoJavaScriptErrors()->click('Dar de alta'), $mobile);
})->with(['desktop' => false, 'mobile' => true]);

it('passes the checks with the employee panel open', function (bool $dark, bool $mobile): void {
    acmeWithEmployees();

    visitPage('organization/employees', '/admin/acme/employees', $dark, $mobile, fn (AwaitableWebpage $page) => $page
        ->click('Dar de alta')
        ->assertSee('Con al menos uno de los dos basta.'));
})->with($looks);

it('deactivates an employee and reactivates them from the deactivated ones', function (): void {
    acmeWithEmployees();

    visit('/admin/acme/employees')
        ->click('[aria-label="Acciones de Ana López"]')->click('Dar de baja')
        ->assertSee('¿Dar de baja a Ana López?')
        ->assertSee('Los días de vacaciones pendientes se calculan a esta fecha.')
        ->assertDisabled('[role="dialog"] button[type="submit"]')
        ->type('#terminated-on', now(config()->string('app.display_timezone'))->subWeek()->toDateString())
        ->click('#deactivation-reason')->click('[role="option"]:has-text("Renuncia")')
        ->press('Dar de baja')
        ->assertSee('Empleado dado de baja.')
        ->assertDontSee('Ana López')
        ->click('nav[aria-label="Estado de las personas"] a:has-text("Bajas")')
        ->assertSee('Ana López')
        ->assertSee('Renuncia')
        ->click('[aria-label="Acciones de Ana López"]')->click('Reactivar')
        ->assertSee('¿Reactivar a Ana López?')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Empleado reactivado.')
        ->assertNoJavaScriptErrors();
});

it('asks who takes the reports of a manager before deactivating them', function (): void {
    $tenant = acmeWithEmployees();
    $ana = Employee::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('name', 'Ana López')->sole();
    Employee::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('name', 'Beto Díaz')->update(['manager_id' => $ana->id]);

    visit('/admin/acme/employees')
        ->click('[aria-label="Acciones de Ana López"]')->click('Dar de baja')
        ->assertSee('Ana López tiene 1 reporte directo. Elige a quién le reportarán.')
        ->assertDisabled('[role="dialog"] button[type="submit"]')
        ->click('#deactivation-reason')->click('[role="option"]:has-text("Mutuo acuerdo")')
        ->assertDisabled('[role="dialog"] button[type="submit"]')
        ->click('#employee-reassign_to')
        ->type('[role="combobox"][aria-controls="employee-reassign_to-options"]', 'carla')
        ->assertSeeIn('#employee-reassign_to-options', 'Carla Ruiz')
        ->keys('[role="combobox"][aria-controls="employee-reassign_to-options"]', 'Enter')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Empleado dado de baja.')
        ->assertSee('Reporta a Carla Ruiz')
        ->assertNoJavaScriptErrors();
});

it('shows Empleados in the sidebar to owner and hr, never to a viewer', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->actingAs(memberOf($tenant, TenantRole::Viewer));

    visit('/admin/acme')->assertSee('Centros de trabajo')->assertDontSee('Empleados');

    $this->actingAs(memberOf($tenant, TenantRole::Hr));

    visit('/admin/acme')->click('[data-sidebar="group-label"] >> text=Personas')->click('[data-sidebar="sidebar"] >> text=Empleados')->assertPathIs('/admin/acme/employees');
});

// E-08: RH opens a person's access (invite, reissue, their keys) from their row, in «Accesos» narrowed to them.
it('opens the access of a person from their row, in «Accesos» narrowed to them', function (): void {
    acmeWithEmployees();

    visit('/admin/acme/employees')
        ->click('[aria-label="Acciones de Ana López"]')->click('Ver su acceso')
        ->assertPathIs('/admin/acme/access')
        ->assertQueryStringHas('q', 'Ana López')
        ->assertSee('Ana López')
        ->assertNoJavaScriptErrors();
});

it('finds a person from the ⌘K palette and opens Empleados narrowed to them', function (): void {
    acmeWithEmployees();

    visit('/admin/acme/employees')
        // The top bar exists only once React mounted the app: the shortcut is listening by then.
        ->assertVisible('@command-palette')
        ->assertScript('() => { window.dispatchEvent(new KeyboardEvent("keydown", { key: "k", metaKey: true })); return true; }')
        ->type('#command-search', 'ló')
        ->assertSeeIn('[role="listbox"] [role="group"]', 'Personas')
        ->assertSee('Ana López')
        ->keys('#command-search', 'Enter')
        ->assertScript(pathBecomes('/admin/acme/employees'), true)
        ->assertPathIs('/admin/acme/employees')
        ->assertScript('() => new URL(location.href).searchParams.get("q")', 'Ana López')
        ->assertNoJavaScriptErrors();
});

it('offers no people in the ⌘K palette to whoever cannot manage the organization', function (): void {
    $tenant = acmeWithEmployees();
    $this->actingAs(memberOf($tenant, TenantRole::Viewer));

    visit('/admin/acme')
        // The top bar exists only once React mounted the app: the shortcut is listening by then.
        ->assertVisible('@command-palette')
        ->assertScript('() => { window.dispatchEvent(new KeyboardEvent("keydown", { key: "k", metaKey: true })); return true; }')
        ->type('#command-search', 'ló')
        ->assertDontSee('Ana López');
});

it('marks the chosen gender with the accent, in one line per choice', function (bool $dark): void {
    acmeWithEmployees(employees: false);

    visitPage('organization/employees', '/admin/acme/employees', $dark, reach: fn (AwaitableWebpage $page) => $page
        ->click('Dar de alta')
        ->click('Hombre')
        ->assertSee('Elige «Otro» si prefieres no decirlo.')
        ->assertScript(<<<'JS'
            () => {
                const probe = document.createElement('span');
                probe.style.color = 'var(--primary)';
                document.body.append(probe);
                const primary = getComputedStyle(probe).color;
                probe.remove();
                const choices = Array.from(document.querySelectorAll('fieldset:has(input[name="gender"]) label'));
                const chosen = choices.find((label) => label.querySelector('input').checked);
                const style = getComputedStyle(chosen);

                return choices.length === 3
                    && style.borderTopColor === primary
                    && style.borderTopWidth === '2px'
                    && Number(style.fontWeight) >= 500
                    && new Set(choices.map((label) => Math.round(label.getBoundingClientRect().height))).size === 1
                    && choices.every((label) => label.getBoundingClientRect().height <= 46);
            }
            JS, true));
})->with(['light' => false, 'dark' => true]);

it('keeps the work center and the area apart and as wide as each other when the center has a long name', function (): void {
    $tenant = acmeWithEmployees();
    WorkCenter::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('name', 'Planta Norte')
        ->update(['name' => 'Centro de distribución y logística del Bajío, Querétaro Norte']);

    visit('/admin/acme/employees')
        ->click('[aria-label="Acciones de Ana López"]')->click('Editar')
        ->assertSee('Dónde trabaja')
        ->assertScript(<<<'JS'
            () => {
                const center = document.querySelector('#employee-work_center_id').getBoundingClientRect();
                const area = document.querySelector('#employee-area').getBoundingClientRect();
                return area.left - center.right >= 15 && Math.abs(area.width - center.width) <= 1;
            }
            JS, true)
        ->assertNoJavaScriptErrors();
});

it('keeps a long choice of a Combobox from widening its column in a row of equal columns', function (): void {
    acmeWithEmployees();

    visit('/admin/acme/employees')
        ->click('[aria-label="Acciones de Ana López"]')->click('Editar')
        ->assertSee('Dónde trabaja')
        // Wherever a screen puts the trigger in a row of equal columns, a long choice must not widen its column.
        ->assertScript(<<<'JS'
            () => {
                const trigger = document.querySelector('#employee-work_center_id');
                trigger.querySelector('span').textContent = 'Centro de distribución y logística del Bajío, Querétaro Norte';
                const row = document.createElement('div');
                row.style.cssText = 'display:grid;grid-template-columns:1fr 1fr;width:400px';
                trigger.parentElement.insertBefore(row, trigger);
                row.append(trigger, document.createElement('span'));
                const fits = trigger.getBoundingClientRect().width <= 200;
                row.replaceWith(trigger);
                return fits;
            }
            JS, true);
});

it('writes a person\'s CURP in their file, says it is pending without one and shows only its last four characters once kept', function (): void {
    acmeWithEmployees();

    visit('/admin/acme/employees')
        ->click('[aria-label="Acciones de Ana López"]')->click('Editar')
        ->assertSeeIn('[data-slot="sheet-content"]', 'Pendiente')
        ->assertSee('El registro de jornada que entregas a la autoridad la pide (Disposición Cuarta, fr. III).')
        ->type('#employee-curp', 'hegg560427mvzrrl05')
        ->click('[data-slot="sheet-content"] button[type="submit"]')
        ->assertSee('La CURP no tiene un formato válido.')
        ->clear('#employee-curp')
        ->type('#employee-curp', 'hegg560427mvzrrl04')
        ->click('[data-slot="sheet-content"] button[type="submit"]')
        ->assertSee('Empleado actualizado.')
        ->click('[aria-label="Acciones de Ana López"]')->click('Editar')
        ->assertSee('••••••••••••••RL04')
        ->assertDontSee('HEGG560427')
        ->click('Cambiar')
        ->assertVisible('#employee-curp')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(Employee::query()->withoutGlobalScopes()->where('name', 'Ana López')->sole()->curp)->toBe('HEGG560427MVZRRL04');
});

it('shows only the people without a CURP, with a column that says so and never the CURP, and everyone again', function (bool $dark, bool $mobile): void {
    $tenant = acmeWithEmployees();
    Employee::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('name', 'Beto Díaz')->sole()
        ->forceFill(['curp' => 'HEGG560427MVZRRL04'])->save();

    visitPage('organization/employees', '/admin/acme/employees', $dark, $mobile)
        ->assertSeeIn('[data-test="curp-notice"]', 'A 2 personas les falta la CURP.')
        ->assertSeeIn('[data-test="curp-notice"]', 'Disposición Cuarta, fr. III')
        ->click('Ver a las 2')
        ->waitForText('Sin CURP')
        ->assertQueryStringHas('without_curp', '1')
        ->assertSee('Ana López')
        ->assertSee('Carla Ruiz')
        ->assertDontSee('Beto Díaz')
        ->assertDontSee('HEGG560427')
        ->click('Ver a todas')
        ->waitForText('Beto Díaz')
        ->assertQueryStringMissing('without_curp')
        ->assertNoJavaScriptErrors();
})->with($looks);
