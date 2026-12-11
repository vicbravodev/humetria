<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Tests\Support\OfflineDeliveries;

/** The Monday of last week, the one overviewPanel fills (the panel opens on the week going). */
function lastWeek(): string
{
    return CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek()->toDateString();
}

/** RH's panel with a center whose people worked last week: Ana confirmed, Carla worked 13 h on Tuesday; only Ana has a schedule. */
function overviewPanel(): string
{
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek();
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Ana López', 'job_title' => 'Operadora']);
    $carla = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Carla Ruiz', 'job_title' => 'Analista']);
    WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'week_start' => $monday->toDateString()]);
    AttendanceSchedule::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id]);

    foreach ([[MarkType::Start, 7], [MarkType::End, 20]] as [$type, $hour]) {
        AttendanceMark::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $carla->id, 'work_center_id' => $plant->id, 'type' => $type, 'marked_at' => $monday->addDay()->setTime($hour, 0)->utc()]);
    }

    return $url;
}

it('shows RH the week by state and its people', function (bool $dark, bool $mobile): void {
    $url = overviewPanel();

    visitPage('attendance/index', "{$url}/attendance?week=".lastWeek(), $dark, $mobile)
        ->assertSee('Asistencia')
        ->assertSee('Topes en riesgo')
        ->assertSee('Ana López')
        ->assertSee('Confirmada')
        ->assertSee('Carla Ruiz')
        ->assertSee('Un día de más de 12 h')
        ->assertSee('Necesita tu atención')
        ->assertSee('1 centro sin zonas')
        ->assertSee('1 persona cerca o por encima de un tope legal')
        ->assertSee('Puesta en marcha:')
        ->assertSee('Seguir con la puesta en marcha')
        ->assertSee('Semanas confirmadas')
        ->assertSee('1 de 2')
        ->assertSee('Tiempo extra')
        ->assertScript(overviewRowHas('Carla Ruiz', 'Sin horario'), true)
        ->assertScript(overviewRowHas('Ana López', 'Sin horario'), false);
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('tells RH who went past the internal cap, apart from the legal warnings and only to tell (criterio 2.3)', function (bool $dark, bool $mobile): void {
    $url = overviewPanel();
    // Carla's 5 h of overtime go past a cap of 4.
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => Tenant::query()->where('slug', 'acme')->value('id'), 'internal_overtime_cap_hours' => 4]);

    visitPage('attendance/index', "{$url}/attendance?week=".lastWeek(), $dark, $mobile)
        ->assertSee('1 persona pasó tu tope interno de horas extra')
        ->assertSee('Solo te avisa')
        ->assertSee('Pasó tu tope de 4 h')
        ->assertSee('Un día de más de 12 h')
        ->assertScript(overviewRowHas('Carla Ruiz', 'Pasó tu tope de 4 h'), true)
        ->assertScript(overviewRowHas('Ana López', 'Pasó tu tope'), false);
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
]);

it('asks RH to verify the marks made without a connection that have flags, with a number and the way to them', function (bool $dark, bool $mobile): void {
    $url = overviewPanel();
    $ana = Employee::query()->where('name', 'Ana López')->sole();
    OfflineDeliveries::accepted($ana, CarbonImmutable::now('America/Mexico_City')->subDays(2)->setTime(9, 0)->format('Y-m-d H:i'), flags: [App\Modules\Attendance\Enums\ReviewFlag::NoPosition]);

    visitPage('attendance/index', "{$url}/attendance", $dark, $mobile)
        ->assertSee('1 marca sin conexión por verificar')
        ->assertSee('Cuentan en las horas mientras tanto.')
        ->assertSee('Verificar marcas')
        ->assertDontSee('Ana López marcó');
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

it('sets the three figures of the week in a row, one under another on a phone, with one primary button on the page', function (): void {
    $page = visitPage('attendance/index', overviewPanel().'/attendance');
    $rows = '() => new Set([...document.querySelectorAll(\'[data-slot="kpi-card"]\')].map((card) => Math.round(card.getBoundingClientRect().top))).size';
    $primaries = '() => document.querySelectorAll(\'[data-slot="sidebar-inset"] [data-slot="button"].bg-primary\').length';

    resizeTo($page, 1440)->assertScript($rows, 1)->assertScript($primaries, 1);
    resizeTo($page, 375)->assertScript($rows, 3);
});

it('opens on today while the week is going, in three figures, with the week one choice away', function (bool $dark, bool $mobile): void {
    $url = overviewPanel();
    $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->toDateString();

    visitPage('attendance/index', "{$url}/attendance?week={$monday}", $dark, $mobile)
        ->assertSee('Qué periodo ver')
        ->assertSee('Sin llegar')
        ->assertSee('Con retardo')
        ->assertSee('Jornadas abiertas de ayer')
        ->assertDontSee('Semanas confirmadas')
        ->click('La semana')
        ->assertSee('Semanas confirmadas')
        ->assertDontSee('Jornadas abiertas de ayer');
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

it('says under today\'s figures how many marked today on a visit at another center (criterio 4.2)', function (): void {
    $url = overviewPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    workIn($tenant);
    $ana = Employee::query()->where('name', 'Ana López')->sole();
    AttendanceMark::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id, 'type' => MarkType::Start,
        'marked_at' => now()->subMinute(), 'visit_center_id' => WorkCenter::factory()->for($tenant)->create(['name' => 'Oficinas Tijuana'])->id,
    ]);
    $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->toDateString();

    visitPage('attendance/index', "{$url}/attendance?week={$monday}")
        ->assertSee('Hoy de visita: 1 persona marcó en otro centro habilitado para ella; su semana sigue en su centro.')
        ->assertNoJavaScriptErrors();
});

it('opens a week that ended on its figures, with today one choice away', function (): void {
    visitPage('attendance/index', overviewPanel().'/attendance?week='.lastWeek())
        ->assertSee('Semanas confirmadas')
        ->click('Hoy')
        ->assertSee('Sin llegar')
        ->assertNoJavaScriptErrors();
});

it('fits today and the week at the widths RH uses, with no side scroll', function (int $width): void {
    $url = overviewPanel();
    $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->toDateString();
    $fits = '() => document.documentElement.scrollWidth <= window.innerWidth';

    $page = resizeTo(visitPage('attendance/index', "{$url}/attendance?week={$monday}"), $width)->assertSee('Sin llegar')->assertScript($fits, true);
    $page->click('La semana')->assertSee('Semanas confirmadas')->assertScript($fits, true);
})->with([1350, 2000]);

it('fits the people of the week in the page at the widths RH uses, with no column cut off', function (int $width): void {
    $url = overviewPanel();

    $page = visit("{$url}/attendance")->assertSee('Persona por persona');

    resizeTo($page, $width)
        ->assertScript('() => { const box = document.querySelector(\'[data-slot="table-container"]\'); return box.scrollWidth <= box.clientWidth; }', true);
})->with([1350, 2000]);

it('keeps the answer column and its actions inside the table with long notices and a dispute, at every width', function (int $width): void {
    $url = overviewPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    $plant = WorkCenter::query()->where('name', 'Planta Norte')->firstOrFail();
    $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek();
    $juan = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Juan Carlos Garza Villarreal', 'job_title' => 'Supervisor de producción']);
    AttendanceSchedule::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $juan->id]);

    foreach (range(0, 4) as $day) {
        foreach ([[MarkType::Start, 7], [MarkType::End, 19]] as [$type, $hour]) {
            AttendanceMark::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $juan->id, 'work_center_id' => $plant->id, 'type' => $type, 'marked_at' => $monday->addDays($day)->setTime($hour, 0)->utc()]);
        }
    }

    $daniela = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Daniela Guerrero Lozano', 'job_title' => 'Recepcionista']);
    AttendanceSchedule::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $daniela->id]);
    WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $tenant->id, 'employee_id' => $daniela->id, 'week_start' => $monday->toDateString(), 'reason' => 'El jueves me quedé hasta las 19:10 por la junta de ventas; el registro dice que salí antes.']);

    $page = resizeTo(visit("{$url}/attendance?week={$monday->toDateString()}")->assertSee('Persona por persona'), $width)->assertSee('Rebasó el tope semanal de horas extra')->assertSee('Resolver')->assertSee('Fijar horario');

    // Every action of a row is whole inside the frame of the table, and the frame has nothing to scroll sideways.
    $page->assertScript(<<<'JS'
        () => {
            const box = document.querySelector('[data-slot="table-container"]');
            const frame = box.getBoundingClientRect();
            const actions = [...box.querySelectorAll('tbody a, tbody button')].filter((action) => /Resolver|Fijar horario/.test(action.textContent));
            const inside = actions.every((action) => { const rect = action.getBoundingClientRect(); return rect.left >= frame.left - 0.5 && rect.right <= frame.right + 0.5; });
            return actions.length >= 2 && inside && box.scrollWidth <= box.clientWidth && document.documentElement.scrollWidth <= window.innerWidth;
        }
        JS, true)
        // A name breaks between words at most once: never one word a line.
        ->assertScript('() => [...document.querySelectorAll(\'tbody a[href*="/attendance/people/"]\')].every((name) => name.getBoundingClientRect().height <= Math.max(44, 2 * parseFloat(getComputedStyle(name).lineHeight)) + 1)', true);
})->with([375, 1024, 1350, 2000]);

it('names where each page of Asistencia sits as the rest of the panel does: Tiempo › Asistencia, with the page in its tab', function (): void {
    $url = overviewPanel();
    $crumbs = '() => [...document.querySelectorAll(\'nav[aria-label="Ruta"] li\')].map((crumb) => crumb.textContent.trim()).filter((text) => text !== "").join(" › ")';
    $carla = Employee::query()->where('name', 'Carla Ruiz')->sole();

    visit("{$url}/attendance")->assertSee('Persona por persona')->assertScript($crumbs, 'Tiempo › Asistencia')->assertSeeIn('[data-slot="page-tabs"] [aria-current="page"]', 'Resumen');
    visit("{$url}/attendance/corrections")->assertSee('Correcciones')->assertScript($crumbs, 'Tiempo › Asistencia')->assertSeeIn('[data-slot="page-tabs"] [aria-current="page"]', 'Correcciones');
    visit("{$url}/attendance/schedules")->assertSee('Horarios')->assertScript($crumbs, 'Tiempo › Asistencia')->assertSeeIn('[data-slot="page-tabs"] [aria-current="page"]', 'Horarios');
    visit("{$url}/attendance/people/{$carla->id}")->assertSee('Carla Ruiz')->assertScript($crumbs, 'Resumen › Carla Ruiz');
});

/** A script that says whether the row of a person in the people list reads a text. */
function overviewRowHas(string $name, string $text): string
{
    return "() => [...document.querySelectorAll('tbody tr')].find((row) => row.textContent.includes('{$name}'))?.textContent.includes('{$text}') ?? null";
}

it('takes RH from «Sin horario» to that person on the schedules page', function (): void {
    $url = overviewPanel();

    visit("{$url}/attendance")
        ->click('Sin horario')
        ->waitForText('Fijar horario')
        ->assertPathIs("{$url}/attendance/schedules")
        ->assertQueryStringHas('status', 'unscheduled')
        ->assertSee('Carla Ruiz')
        ->assertDontSee('Ana López')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('takes RH from a person\'s name to their page, on the same week', function (): void {
    $url = overviewPanel();
    $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek()->toDateString();

    visit("{$url}/attendance?week={$monday}")
        ->click('Carla Ruiz')
        ->waitForText('Últimas semanas')
        ->assertPathBeginsWith("{$url}/attendance/people/")
        ->assertQueryStringHas('week', $monday)
        ->assertSee('Carla Ruiz')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('takes RH to the weeks at risk from what asks for their attention, and to the week before', function (): void {
    $url = overviewPanel();

    // The first thing that asks for RH's attention is the weeks at risk; the weeks without an answer follow.
    visit("{$url}/attendance?week=".lastWeek())
        ->click('Ver quiénes')
        ->waitForText('Carla Ruiz')
        ->assertQueryStringHas('status', 'at_risk')
        ->assertDontSee('Ana López')
        ->click('[aria-label="Otras semanas"] a >> nth=0')
        ->waitForText('Ninguna semana en riesgo')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('shows a company with no centers what to do first', function (bool $dark): void {
    $url = signInToPanel();

    visitPage('attendance/index', "{$url}/attendance", $dark)
        ->assertSee('Aún no hay centros de trabajo')
        ->assertSee('Ir a centros de trabajo');
})->with(['light' => [false], 'dark' => [true]]);

it('takes RH from the sidebar to the overview and to the corrections', function (): void {
    $url = overviewPanel();

    visit($url)
        ->click('[data-sidebar="sidebar"] >> text=Tiempo')
        ->assertScript(settled(), true)
        ->click('[data-sidebar="sidebar"] >> text=Asistencia')
        ->waitForText('Persona por persona')
        ->assertPathIs("{$url}/attendance")
        // Asistencia's pages are the tabs under its header.
        ->click('[data-slot="page-tabs"] >> text=Correcciones')
        ->waitForText('No hay correcciones pendientes')
        ->assertPathIs("{$url}/attendance/corrections")
        ->assertNoJavaScriptErrors();
});

it('shows RH a disputed week with its reason and resolves it with a note, from a phone too', function (bool $dark, bool $mobile): void {
    $url = overviewPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    $bob = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::query()->where('name', 'Planta Norte')->value('id'), 'name' => 'Bob Díaz', 'job_title' => 'Almacenista']);
    $week = WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $tenant->id, 'employee_id' => $bob->id, 'week_start' => CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek()->toDateString()]);

    $page = accessible(visitPage('attendance/index', "{$url}/attendance?week=".lastWeek().'&status=disputed', $dark, $mobile)
        ->assertSee('Bob Díaz')
        ->assertSee('El martes salí a las 18:00, no a las 16:00.')
        ->click('Resolver')
        ->waitForText('Resolver la objeción de Bob Díaz'), 1)
        ->type('#dispute-note', 'Revisamos el lector: saliste a las 16:00. Confirma tu semana otra vez.')
        ->click('Resolver objeción')
        ->waitForText('Objeción resuelta');

    expect($week->fresh()?->resolution_note)->toBe('Revisamos el lector: saliste a las 16:00. Confirma tu semana otra vez.');
    $page->assertNoJavaScriptErrors()->assertScript(cspViolations(), '[]');
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

it('tells a viewer a week was disputed, never in the person\'s words, and offers nothing to resolve', function (): void {
    $url = overviewPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    $bob = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::query()->where('name', 'Planta Norte')->value('id'), 'name' => 'Bob Díaz', 'job_title' => 'Almacenista']);
    WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $tenant->id, 'employee_id' => $bob->id, 'week_start' => CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek()->toDateString()]);
    $this->actingAs(memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Viewer));

    accessible(visitPage('attendance/index', "{$url}/attendance?week=".lastWeek().'&status=disputed')
        ->assertSee('Bob Díaz')
        ->assertSee('Objetó la semana.')
        ->assertDontSee('El martes salí a las 18:00, no a las 16:00.')
        ->assertDontSee('Resolver'))
        ->assertNoJavaScriptErrors();
});

it('keeps the name of a person on one line in the overview, up to two on a narrower table', function (int $width, int $lines): void {
    $url = overviewPanel();
    Employee::query()->where('name', 'Carla Ruiz')->update(['name' => 'Carla Domínguez Hernández']);

    visit("{$url}/attendance")->resize($width, 900)
        ->assertSee('Carla Domínguez')
        ->assertScript("() => { const names = [...document.querySelectorAll('tbody td:first-child a.font-medium')]; return names.length > 0 && names.every((name) => name.getBoundingClientRect().height <= {$lines} * parseFloat(getComputedStyle(name).lineHeight) + 1); }", true);
})->with([[2000, 1], [1350, 2]]);

it('keeps both ways to another week on the screen of a phone', function (int $width): void {
    $url = overviewPanel();
    $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek()->toDateString();

    visit("{$url}/attendance?week={$monday}")->resize($width, 800)
        ->assertSee('Semana del')
        ->assertScript('() => { const links = [...document.querySelectorAll(\'[aria-label="Otras semanas"] a\')]; return links.length === 2 && links.every((link) => link.getBoundingClientRect().right <= innerWidth && link.scrollWidth <= link.clientWidth); }', true);
})->with([320, 375]);
