<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Attendance\Enums\WorkMode;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\EmployeeFactory;

/** RH's panel with a center: Ana works Monday to Friday 8 h; Bob has no schedule yet. */
function schedulesPanel(): string
{
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Ana López', 'job_title' => 'Operadora']);
    EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Bob Díaz', 'job_title' => 'Almacenista']);
    AttendanceSchedule::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id]);

    return $url;
}

it('shows RH each person\'s schedule and who has none', function (bool $dark, bool $mobile): void {
    $url = schedulesPanel();

    visitPage('attendance/schedules', "{$url}/attendance/schedules", $dark, $mobile)
        ->assertSee('Horarios')
        ->assertSee('1 persona no tiene horario.')
        ->assertSee('L–V 8 h')
        ->assertSee('40 h')
        ->assertSee('de 48 h')
        ->assertSee('Sáb y dom de descanso')
        ->assertSee('Diurna · Presencial')
        ->assertSee('Sin horario');
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('fits the table in the window without scrolling sideways, and opens a person\'s schedule from «…»', function (int $width): void {
    $url = schedulesPanel();

    visit("{$url}/attendance/schedules")->resize($width, 900)
        ->assertSee('Diurna · Presencial')
        ->assertScript('() => { const frame = document.querySelector(\'[data-slot="table-container"]\'); return frame.scrollWidth <= frame.clientWidth; }', true)
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->assertSee('Horario de Bob Díaz')
        ->assertNoJavaScriptErrors();
})->with([1024, 1440, 1920]);

it('puts the days of a schedule under its bars beside the menu of a laptop, and beside them from 1280 px', function (): void {
    $url = schedulesPanel();
    $under = '() => { const days = [...document.querySelectorAll("td span")].find((span) => span.textContent === "L–V 8 h"); const bars = days.closest("td").querySelector("[role=group]").getBoundingClientRect(); return days.getBoundingClientRect().top >= bars.bottom; }';

    $page = resizeTo(visitPage('attendance/schedules', "{$url}/attendance/schedules"), 1024, 900)->assertSee('L–V 8 h');
    $page->assertScript($under, true);
    resizeTo($page, 1350, 900)->assertScript($under, false);
});

it('opens the schedule from the row\'s «…», with time fields that are not cut off', function (): void {
    $url = schedulesPanel();

    visit("{$url}/attendance/schedules")->resize(1440, 900)
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->assertSee('Entra a las')
        ->assertPresent('[role="dialog"][data-slot="sheet-content"]')
        ->click('Personalizar días')
        ->assertScript('() => [...document.querySelectorAll(\'[role="dialog"] [data-slot="time-picker"] input\')].filter((input) => input.scrollWidth > input.clientWidth).length', 0);
});

it('lets RH fix a schedule, with the week\'s total and a note above the year\'s maximum', function (): void {
    $url = schedulesPanel();

    visit("{$url}/attendance/schedules")
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->assertSee('Horario de Bob Díaz')
        ->assertSee('40 h a la semana')
        ->assertDontSee('al día:')
        ->click('[aria-label="Cambiar la jornada"]')
        ->click('Nocturna')
        ->assertSee('La jornada nocturna es de hasta 7 h al día: el lunes, el martes, el miércoles, el jueves y el viernes tienen más, y lo que pase de 7 h cuenta como tiempo extra.')
        ->click('Trabaja a distancia')
        ->click('Personalizar días')
        ->click('#schedule-rest-6')
        ->fill('#schedule-day-6', '9,5')
        ->assertSee('49 h 30 min a la semana')
        ->assertSee('Son 1 h 30 min más que el máximo ordinario')
        ->assertDontSee('tiempo extra que la ley permite')
        ->fill('#schedule-day-6', '19')
        ->assertSee('Además, pasa de las 9 h de tiempo extra que la ley permite a la semana.')
        ->fill('#schedule-day-6', '4')
        ->assertDontSee('más que el máximo ordinario')
        ->click('Guardar horario')
        ->waitForText('Horario de Bob Díaz guardado.')
        ->assertDontSee('no tiene horario')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    $bob = Employee::query()->withoutGlobalScopes()->where('name', 'Bob Díaz')->sole();
    workIn(Tenant::query()->where('slug', 'acme')->sole());
    expect(AttendanceSchedule::query()->where('employee_id', $bob->id)->sole())
        ->shift_type->toBe(ShiftType::Night)->work_mode->toBe(WorkMode::Remote)
        ->minutes_by_weekday->toBe([1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 240, 7 => 0]);
});

it('lets RH set the time each day starts, optional, and keeps it', function (): void {
    $url = schedulesPanel();

    visit("{$url}/attendance/schedules")
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->assertSee('Opcional. Sin hora de entrada, el día no tiene retardo')
        ->click('Personalizar días')
        ->fill('#schedule-start-1', '09:00')
        ->fill('#schedule-start-2', '09:00')
        ->fill('#schedule-start-5', '08:30')
        ->click('Guardar horario')
        ->waitForText('Horario de Bob Díaz guardado.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    $bob = Employee::query()->withoutGlobalScopes()->where('name', 'Bob Díaz')->sole();
    workIn(Tenant::query()->where('slug', 'acme')->sole());
    expect(AttendanceSchedule::query()->where('employee_id', $bob->id)->sole()->starts_by_weekday)
        ->toBe([1 => 540, 2 => 540, 3 => null, 4 => null, 5 => 510, 6 => null, 7 => null]);
});

it('sets the same start time on every working day with one field, and shows it in the summary of the schedule', function (): void {
    $url = schedulesPanel();

    visit("{$url}/attendance/schedules")
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->fill('#schedule-start', '09:00')
        ->click('Personalizar días')
        ->assertValue('#schedule-start-1', '09:00')
        ->assertValue('#schedule-start-5', '09:00')
        ->assertMissing('#schedule-start-6')
        ->click('Guardar horario')
        ->waitForText('Horario de Bob Díaz guardado.')
        ->assertSee('Entrada 09:00')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('lets RH choose people and fix the same schedule for all of them, from a template', function (): void {
    $url = schedulesPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $plant = WorkCenter::query()->where('name', 'Planta Norte')->sole();
    EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Carla Ruiz', 'job_title' => 'Analista']);

    visit("{$url}/attendance/schedules")
        ->assertDontSee('personas elegidas')
        ->click('[aria-label="Elegir a Bob Díaz"]')
        ->assertSee('1 persona elegida')
        ->click('[aria-label="Elegir a Carla Ruiz"]')
        ->assertSee('2 personas elegidas')
        ->click('Fijar el mismo horario')
        ->assertSee('Horario para 2 personas')
        ->assertSee('Bob Díaz y Carla Ruiz')
        ->assertDontSee('queda en su historial')
        ->click('Lunes a sábado')
        ->assertSee('48 h a la semana')
        ->click('Nocturno')
        ->assertSee('35 h a la semana')
        ->click('L–V 8 h · 40 h')
        ->assertSee('40 h a la semana')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Horario guardado para 2 personas.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    workIn($tenant);
    expect(AttendanceSchedule::query()->count())->toBe(3)
        ->and(AttendanceSchedule::query()->where('shift_type', ShiftType::Day)->count())->toBe(3);
});

it('shows what a person has today, coming and before, and starts a new schedule today without erasing the old one', function (bool $dark, bool $mobile): void {
    $url = schedulesPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    workIn($tenant);
    $ana = Employee::query()->where('name', 'Ana López')->sole();
    AttendanceSchedule::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'valid_from' => now()->subDays(30)->toDateString(), 'minutes_by_weekday' => [1 => 420, 2 => 420, 3 => 420, 4 => 420, 5 => 420, 6 => 0, 7 => 0]]);
    AttendanceSchedule::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'valid_from' => now()->addDays(20)->toDateString(), 'minutes_by_weekday' => [1 => 360, 2 => 360, 3 => 360, 4 => 360, 5 => 360, 6 => 0, 7 => 0]]);

    visitPage('attendance/schedules', "{$url}/attendance/schedules", $dark, $mobile)
        ->assertSee('Cambia el')
        ->click('[aria-label="Acciones de Ana López"]')
        ->click('Cambiar horario')
        ->assertSee('Horarios de Ana López')
        ->assertSee('Próximo')
        ->assertSee('Vigente')
        ->assertSee('Anterior')
        ->assertSee('Desde siempre')
        ->assertSee('Empieza el')
        ->assertScript('() => document.querySelector(\'[name="valid_from"]\').value', now(config()->string('app.display_timezone'))->toDateString())
        ->click('Guardar horario')
        ->waitForText('Horario de Ana López guardado.')
        ->assertNoJavaScriptErrors();

    expect(AttendanceSchedule::query()->where('employee_id', $ana->id)->count())->toBe(4)
        ->and(AttendanceSchedule::query()->where('employee_id', $ana->id)->where('valid_from', now(config()->string('app.display_timezone'))->toDateString())->exists())->toBeTrue();
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

it('tells RH that the schedule someone had stays in their history, and lets them clear the choice', function (): void {
    $url = schedulesPanel();

    visit("{$url}/attendance/schedules")
        ->click('[aria-label="Elegir a Ana López"]')
        ->click('[aria-label="Elegir a Bob Díaz"]')
        ->click('Fijar el mismo horario')
        ->assertSee('1 de ellas ya tiene horario: el anterior queda en su historial.')
        ->click('Cancelar')
        ->click('Quitar selección')
        ->assertDontSee('personas elegidas');
});

it('chooses everyone of the page from the head of the column', function (): void {
    $url = schedulesPanel();

    visit("{$url}/attendance/schedules")
        ->click('[aria-label="Elegir a todas las personas de esta página"]')
        ->assertSee('2 personas elegidas');
});

it('shows a viewer the schedules without choosing anyone', function (): void {
    $url = schedulesPanel();
    $this->actingAs(memberOf(Tenant::query()->where('slug', 'acme')->sole(), TenantRole::Viewer));

    visitPage('attendance/schedules', "{$url}/attendance/schedules")
        ->assertSee('Ana López')
        ->assertSee('Solo lectura')
        ->assertSee('Tu rol puede ver esta pantalla, pero no modificar nada. Pide al dueño o a RH que te den permiso de edición.')
        ->assertScript('() => document.querySelectorAll("[aria-label^=\'Elegir a\']").length', 0);
});

it('fills the week from a template, keeping the start time as it was, and names the shift its hours say', function (): void {
    $url = schedulesPanel();

    visit("{$url}/attendance/schedules")
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->assertSee('L–V 8 h · S 5 h · 45 h')
        ->assertSee('Jornada diurna')
        ->click('Nocturno')
        ->assertValue('#schedule-start', '')
        ->assertSee('Jornada nocturna')
        ->click('Con sábado medio')
        ->assertValue('#schedule-start', '')
        ->assertSee('45 h a la semana')
        ->assertSee('Sin hora de entrada, el día no tiene retardo; solo se muestra')
        ->fill('#schedule-start', '15:00')
        ->assertSee('Jornada mixta')
        ->click('Lunes a sábado')
        ->assertValue('#schedule-start', '15:00')
        ->assertSee('48 h a la semana')
        ->click('Guardar horario')
        ->waitForText('Horario de Bob Díaz guardado.')
        ->assertNoJavaScriptErrors();

    $bob = Employee::query()->withoutGlobalScopes()->where('name', 'Bob Díaz')->sole();
    workIn(Tenant::query()->where('slug', 'acme')->sole());
    expect(AttendanceSchedule::query()->where('employee_id', $bob->id)->sole())
        ->shift_type->toBe(ShiftType::Mixed)->work_mode->toBe(WorkMode::Onsite)
        ->minutes_by_weekday->toBe([1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 480, 7 => 0])
        ->starts_by_weekday->toBe([1 => 900, 2 => 900, 3 => 900, 4 => 900, 5 => 900, 6 => 900, 7 => null]);
});

it('copies the schedule of someone who has one', function (): void {
    $url = schedulesPanel();
    $ana = Employee::query()->withoutGlobalScopes()->where('name', 'Ana López')->sole();
    AttendanceSchedule::query()->withoutGlobalScopes()->where('employee_id', $ana->id)->update([
        'minutes_by_weekday' => [1 => 420, 2 => 420, 3 => 420, 4 => 420, 5 => 420, 6 => 420, 7 => 0],
        'starts_by_weekday' => [1 => 420, 2 => 420, 3 => 420, 4 => 420, 5 => 420, 6 => 420, 7 => null],
    ]);

    visit("{$url}/attendance/schedules")
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->click('#schedule-copy')
        ->click('[role="option"]')
        ->assertSee('42 h a la semana')
        ->assertValue('#schedule-start', '07:00')
        ->click('Guardar horario')
        ->waitForText('Horario de Bob Díaz guardado.')
        ->assertNoJavaScriptErrors();

    $bob = Employee::query()->withoutGlobalScopes()->where('name', 'Bob Díaz')->sole();
    workIn(Tenant::query()->where('slug', 'acme')->sole());
    expect(AttendanceSchedule::query()->where('employee_id', $bob->id)->sole())
        ->minutes_by_weekday->toBe([1 => 420, 2 => 420, 3 => 420, 4 => 420, 5 => 420, 6 => 420, 7 => 0])
        ->starts_by_weekday->toBe([1 => 420, 2 => 420, 3 => 420, 4 => 420, 5 => 420, 6 => 420, 7 => null]);
});

it('opens «Personalizar días» for a saved week no template gives, with the rest days dimmed and nothing to fill', function (): void {
    $url = schedulesPanel();
    $ana = Employee::query()->withoutGlobalScopes()->where('name', 'Ana López')->sole();
    AttendanceSchedule::query()->withoutGlobalScopes()->where('employee_id', $ana->id)->update([
        'minutes_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 360, 6 => 0, 7 => 0],
    ]);

    visit("{$url}/attendance/schedules")
        ->click('[aria-label="Acciones de Ana López"]')
        ->click('Cambiar horario')
        ->assertValue('#schedule-day-5', '6')
        ->assertMissing('#schedule-day-6')
        ->assertMissing('#schedule-start-7')
        ->assertSee('Día de descanso')
        ->click('#schedule-rest-1')
        ->assertMissing('#schedule-day-1')
        ->assertSee('30 h a la semana')
        ->assertNoJavaScriptErrors();
});

it('fixes a schedule on a phone, for one person and for several', function (bool $dark): void {
    $url = schedulesPanel();

    accessible(visitPage('attendance/schedules', "{$url}/attendance/schedules", $dark, true)
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->click('Lunes a sábado')
        ->click('Personalizar días')
        ->click('[aria-label="Cambiar la jornada"]')
        ->assertScript(settled(), true), 1)
        ->assertScript('() => { const panel = document.querySelector(\'[data-slot="sheet-content"]\'); const edge = panel.getBoundingClientRect().right; return panel.scrollWidth <= panel.clientWidth && [...panel.querySelectorAll("input")].every((input) => input.getBoundingClientRect().right <= edge); }', true)
        ->click('Guardar horario')
        ->waitForText('Horario de Bob Díaz guardado.')
        ->click('[aria-label="Elegir a Ana López"]')
        ->click('[aria-label="Elegir a Bob Díaz"]')
        ->click('Fijar el mismo horario')
        ->assertSee('2 de ellas ya tienen horario: el anterior queda en su historial.')
        ->click('Nocturno')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Horario guardado para 2 personas.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with(['light' => false, 'dark' => true]);

it('says whom each weekday expects and lists, on «Desfasados», whose average day is far from their schedule', function (bool $dark, bool $mobile, int $width): void {
    $url = schedulesPanel();
    $ana = Employee::query()->where('name', 'Ana López')->sole();
    $weekStart = Carbon\CarbonImmutable::now('America/Mexico_City')->startOfWeek();
    // Ana worked 9 h 10 min each weekday of the last 4 whole weeks, with 8 h agreed.
    foreach (range(1, 28) as $back) {
        $day = $weekStart->subDays($back);

        if (! $day->isWeekend()) {
            App\Modules\Attendance\Models\AttendanceMark::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id, 'type' => App\Modules\Attendance\Enums\MarkType::Start, 'marked_at' => $day->setTime(8, 0)->utc()]);
            App\Modules\Attendance\Models\AttendanceMark::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id, 'type' => App\Modules\Attendance\Enums\MarkType::End, 'marked_at' => $day->setTime(17, 10)->utc()]);
        }
    }

    $page = visitPage('attendance/schedules', "{$url}/attendance/schedules", $dark, $mobile)
        ->resize($width, 900)
        ->assertSee('Con horario cada día')
        ->assertSee('Cuántas personas esperas')
        ->assertPresent('[aria-label="Lunes: 1 persona con horario ese día. Es la que esperas que marque."]')
        ->assertPresent('[aria-label="Domingo: nadie tiene horario ese día."]')
        ->assertPresent('a[href*="status=drifted"]');
    $page = openPath($page, "{$url}/attendance/schedules?status=drifted")
        ->waitForText('Trabaja en promedio')
        // Both averages count the same days measured: a schedule with days of different length averages between them.
        ->assertSee('Pactado en promedio')
        ->assertSee('si su horario tiene días de distinta duración')
        // This table has no ribbon of days: its guide is not shown.
        ->assertDontSee('Cada barra es un día')
        ->assertSee('+1 h 10 min al día')
        ->assertSee('En 20 días medidos')
        ->assertSee('9 h 10 min')
        ->assertSee('Revisar horario')
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    pageIsHealthy($page, $mobile);
})->with([
    'light, 1350 px' => [false, false, 1350],
    'dark, 2000 px' => [true, false, 2000],
    'light, phone' => [false, true, 375],
]);
