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

    visitPage('attendance/index', "{$url}/attendance", $dark, $mobile)
        ->assertSee('Asistencia')
        ->assertSee('Topes en riesgo')
        ->assertSee('Ana López')
        ->assertSee('Confirmada')
        ->assertSee('Carla Ruiz')
        ->assertSee('Un día de más de 12 h')
        ->assertSee('Necesita tu atención')
        ->assertSee('1 centro sin zonas')
        ->assertSee('1 persona cerca o por encima de un tope legal')
        ->assertSee('Puesta en marcha')
        ->assertSee('Cómo van las 2 semanas')
        ->assertScript(overviewRowHas('Carla Ruiz', 'Sin horario'), true)
        ->assertScript(overviewRowHas('Ana López', 'Sin horario'), false);
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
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

it('sets the puesta en marcha and what needs RH beside the week, leaving no hole under either', function (): void {
    $page = visitPage('attendance/index', overviewPanel().'/attendance');
    $layout = <<<'JS'
        () => {
            const box = (selector) => document.querySelector(selector).getBoundingClientRect();
            const setup = box('[aria-labelledby="puesta-en-marcha"]');
            const attention = box('[aria-labelledby="atencion"]');
            const week = box('[aria-labelledby="semanas"]');

            return setup.right <= week.left && Math.round(setup.top) === Math.round(week.top)
                ? 'beside' : (week.top >= attention.bottom ? 'below' : 'other');
        }
        JS;
    // The hours split in ordinary and extra reads on one line, as on board A1.
    $hoursLegend = '() => new Set([...document.querySelectorAll(\'[aria-labelledby="semanas"] ul\')].at(-1).querySelectorAll("li").values().map((item) => Math.round(item.getBoundingClientRect().top))).size';

    resizeTo($page, 1440)->assertScript($layout, 'beside')->assertScript($hoursLegend, 1);
    resizeTo($page, 1100)->assertScript($layout, 'below');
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

it('takes RH to the weeks at risk from what asks for their attention, and to the week before', function (): void {
    $url = overviewPanel();

    // The first thing that asks for RH's attention is the weeks at risk; the weeks without an answer follow.
    visit("{$url}/attendance")
        ->click('Ver quiénes')
        ->waitForText('Carla Ruiz')
        ->assertQueryStringHas('status', 'at_risk')
        ->assertDontSee('Ana López')
        ->click('Semana anterior')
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
        ->click('[data-sidebar="sidebar"] >> text=Asistencia')
        ->assertScript(settled(), true)
        ->click('[data-sidebar="sidebar"] >> text=Resumen')
        ->waitForText('Persona por persona')
        ->assertPathIs("{$url}/attendance")
        ->click('[data-sidebar="sidebar"] >> text=Correcciones')
        ->waitForText('Nada por resolver')
        ->assertPathIs("{$url}/attendance/corrections")
        ->assertNoJavaScriptErrors();
});

it('shows RH a disputed week with its reason and resolves it with a note, from a phone too', function (bool $dark, bool $mobile): void {
    $url = overviewPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    $bob = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::query()->where('name', 'Planta Norte')->value('id'), 'name' => 'Bob Díaz', 'job_title' => 'Almacenista']);
    $week = WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $tenant->id, 'employee_id' => $bob->id, 'week_start' => CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek()->toDateString()]);

    $page = accessible(visitPage('attendance/index', "{$url}/attendance?status=disputed", $dark, $mobile)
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

    accessible(visitPage('attendance/index', "{$url}/attendance?status=disputed")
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
        ->assertScript("() => [...document.querySelectorAll('tbody td:first-child span.font-medium')].every((name) => name.getBoundingClientRect().height <= {$lines} * parseFloat(getComputedStyle(name).lineHeight) + 1)", true);
})->with([[2000, 1], [1350, 2]]);

it('keeps both ways to another week on the screen of a phone', function (int $width): void {
    $url = overviewPanel();
    $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek()->toDateString();

    visit("{$url}/attendance?week={$monday}")->resize($width, 800)
        ->assertSee('Semana siguiente')
        ->assertScript('() => [...document.querySelectorAll(\'[aria-label="Otras semanas"] a\')].every((link) => link.getBoundingClientRect().right <= innerWidth && link.scrollWidth <= link.clientWidth)', true);
})->with([320, 375]);
