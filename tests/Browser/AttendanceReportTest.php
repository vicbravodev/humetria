<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\MarkReviewFactory;
use Database\Factories\Organization\EmployeeFactory;
use Tests\Support\OfflineDeliveries;

/** RH's panel with a center whose last week that ended has two days of Ana (one confirmed week) and one of Bob with no end. */
function reportPanel(): array
{
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Ana López', 'job_title' => 'Operadora']);
    $bob = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Bob Díaz', 'job_title' => 'Almacenista']);
    $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek();
    $marks = [
        [$ana, MarkType::Start, $monday->setTime(8, 0)], [$ana, MarkType::End, $monday->setTime(18, 0)],
        [$ana, MarkType::Start, $monday->addDay()->setTime(8, 0)], [$ana, MarkType::End, $monday->addDay()->setTime(16, 0)],
        [$bob, MarkType::Start, $monday->addDays(2)->setTime(9, 0)],
    ];
    foreach ($marks as [$person, $type, $at]) {
        AttendanceMark::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $person->id, 'work_center_id' => $plant->id, 'type' => $type, 'marked_at' => $at->utc()]);
    }
    WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'week_start' => $monday->toDateString()]);

    return [$url, $plant];
}

it('shows RH the report of a center\'s week: its figures, each person\'s days and the download', function (bool $dark, bool $mobile): void {
    [$url, $plant] = reportPanel();

    visitPage('attendance/report', "{$url}/attendance/report?center={$plant->id}", $dark, $mobile)
        ->assertSee('Reporte para la autoridad')
        ->assertSee('Descargar CSV')
        ->assertSee('Ana López')
        ->assertSee('8 h · 2 h doble')
        ->assertSee('Sin marca de fin')
        ->assertSee('Confirmada')
        ->assertSee('Cómo leer este reporte')
        ->assertSee('los días de vacaciones o permiso aprobado, estos sin horas')
        ->assertSee('con cualquier página, búsqueda o filtro')
        ->assertDontSee('Solo aparecen los días con marcas')
        ->assertDontSee('pasar a las siguientes no se vuelve a anotar')
        ->assertSee('cada descarga')
        ->assertDontSee('Ofrecer solo el CSV no se anota')
        ->assertSee('«hora corregida de 08:12 a 08:00»')
        ->assertSee('con el horario vigente de cada persona al generar el reporte')
        ->assertSee('Imprimir')
        ->assertSee('Días confirmados')
        ->assertSee('Antes de mostrarlo en una inspección')
        ->assertSee('1 día sin marca de fin')
        ->assertSee('1 día de una semana que nadie respondió')
        ->assertSee('La evidencia de un día es la de su marca más débil')
        ->assertSee('en un centro en campo, con su ubicación dentro de la precisión de la política')
        ->assertSee('marcó en campo sin una ubicación precisa')
        ->assertScript('() => document.querySelectorAll(\'[role="img"][aria-label^="Horas por día"]\').length', 2);
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

// Jerarquía por pantalla (design-system.md): at most three KPIs; the days with marks are counted in a line below them.
it('shows the period in three figures and counts its days with marks below them', function (): void {
    [$url, $plant] = reportPanel();

    visitPage('attendance/report', "{$url}/attendance/report?center={$plant->id}")
        ->assertScript('() => document.querySelectorAll(\'[aria-label="El periodo en cifras"] .text-kpi\').length', 3)
        ->assertSee('días con marcas, persona por persona');
});

it('shows RH the lateness of a day and the count of each person, apart from the notices', function (): void {
    [$url, $plant] = reportPanel();
    // Ana starts at 07:30 on Mondays and marked at 08:00: 30 minutes late. Her Tuesday has no start time.
    AttendanceSchedule::factory()->create(['tenant_id' => $plant->tenant_id, 'employee_id' => Employee::query()->where('name', 'Ana López')->sole()->id, 'starts_by_weekday' => [1 => 450, 2 => null, 3 => null, 4 => null, 5 => null, 6 => null, 7 => null]]);

    visit("{$url}/attendance/report?center={$plant->id}")
        ->assertSee('Retardo de 30 min')
        ->assertSee('1 retardo')
        ->assertDontSee('2 retardos')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('shows RH who reviewed a mark made without a connection and when, on its day', function (bool $dark, bool $mobile): void {
    [$url, $plant] = reportPanel();
    $ana = Employee::query()->where('name', 'Ana López')->sole();
    $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek();
    $delivery = OfflineDeliveries::accepted($ana, $monday->addDays(3)->setTime(8, 0)->format('Y-m-d H:i'));
    AttendanceMark::factory()->create(['tenant_id' => $plant->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $plant->id, 'type' => MarkType::End, 'marked_at' => $monday->addDays(3)->setTime(16, 0)->utc()]);
    $reviewer = memberOf($plant->tenant, TenantRole::Hr);
    $reviewer->update(['name' => 'Rosa Revisora']);
    MarkReviewFactory::new()->createOne(['tenant_id' => $plant->tenant_id, 'mark_id' => $delivery->mark_id, 'reviewer_id' => $reviewer->id, 'created_at' => $monday->addDays(4)->setTime(10, 30)->utc()]);

    visitPage('attendance/report', "{$url}/attendance/report?center={$plant->id}", $dark, $mobile)
        ->assertSee('Marca sin conexión de las 08:00: verificada por Rosa Revisora el '.$monday->addDays(4)->format('Y-m-d').' 10:30');
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('offers only the CSV for a period too long for the screen, saying why', function (): void {
    [$url, $plant] = reportPanel();

    visit("{$url}/attendance/report?center={$plant->id}&from=2026-01-01&to=2026-06-30")
        ->assertSee('Este periodo se descarga en CSV')
        ->assertSee('Elegiste 181 días y en pantalla mostramos hasta 93.')
        ->assertScript('() => document.querySelector("table") === null', true)
        ->assertDontSee('Ana López')
        ->assertSee('Ofrecer solo el CSV no se anota; cada descarga sí.')
        ->assertDontSee('Abrir el reporte de un centro queda en la bitácora')
        ->assertDontSee('con cualquier página, búsqueda o filtro')
        ->assertAttributeContains('section[data-slot="empty-state"] a:has-text("Descargar CSV")', 'href', "/attendance/report/export?center={$plant->id}&from=2026-01-01&to=2026-06-30")
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('asks for a center first', function (): void {
    [$url] = reportPanel();

    visitPage('attendance/report', "{$url}/attendance/report")
        ->assertSee('Elige un centro de trabajo')
        ->assertDontSee('Descargar CSV');
});

it('takes RH from the sidebar to the report, a center and its days, with the CSV to download', function (): void {
    [$url, $plant] = reportPanel();

    visit($url)
        ->click('[data-sidebar="sidebar"] >> text=Tiempo')
        // Each fold unfolds with a 200 ms animation, the family's tools and then Asistencia's pages: the next click waits for it.
        ->assertScript(settled(), true)
        ->click('[data-sidebar="sidebar"] >> text=Asistencia')
        ->assertScript(eventually('() => document.querySelector(\'[data-sidebar="sidebar"] a[href$="/attendance/report"]\')?.checkVisibility() === true'), true)
        ->assertScript(settled(), true)
        ->click('[data-sidebar="sidebar"] >> text=Reporte para la autoridad')
        ->waitForText('Elige un centro de trabajo')
        ->assertPathIs("{$url}/attendance/report")
        ->assertAttribute('[data-sidebar="sidebar"] a[href$="/attendance/report"]', 'data-active', 'true')
        ->click('#report-center')
        ->type('[role="combobox"][aria-controls="report-center-options"]', 'norte')
        ->click('[role="option"]:has-text("Planta Norte")')
        ->click('button:has-text("Ver reporte")')
        ->waitForText('Día por día')
        ->assertSee('Ana López')
        ->assertSee('Bob Díaz')
        ->assertAttributeContains('a:has-text("Descargar CSV")', 'href', "/attendance/report/export?center={$plant->id}")
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('lists only the people with flags or an unanswered week from the tabs, and goes back to everyone', function (): void {
    [$url, $plant] = reportPanel();

    visit("{$url}/attendance/report?center={$plant->id}")
        ->assertSee('Ana López')
        ->assertSee('Bob Díaz')
        ->click('nav[aria-label="Qué personas ver"] >> text=Con avisos')
        ->waitForText('Sin marca de fin')
        ->assertDontSee('Ana López')
        ->assertSee('Bob Díaz')
        ->assertQueryStringHas('show', 'flagged')
        ->click('nav[aria-label="Qué personas ver"] >> text=Todas')
        ->waitForText('Ana López')
        ->assertSee('Bob Díaz')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('lets RH pick a usual period, and opens the two days only for «Otro»', function (): void {
    [$url, $plant] = reportPanel();

    visit("{$url}/attendance/report?center={$plant->id}")
        ->assertChecked('input[name="period"][value="last-week"]')
        ->assertMissing('#report-from')
        ->click('label:has-text("Otro")')
        ->assertVisible('#report-from')
        ->assertVisible('#report-to')
        ->click('label:has-text("Esta semana")')
        ->assertMissing('#report-from')
        ->assertNoJavaScriptErrors();
});

it('offers to shorten a period too long for the screen to what the screen shows', function (): void {
    [$url, $plant] = reportPanel();

    visit("{$url}/attendance/report?center={$plant->id}&from=2026-01-01&to=2026-06-30")
        ->assertSee('Acortar a 93 días')
        ->click('a:has-text("Acortar a 93 días")')
        ->waitForText('Día por día')
        ->assertQueryStringHas('from', '2026-01-01')
        ->assertQueryStringHas('to', '2026-04-03')
        ->assertDontSee('Este periodo se descarga en CSV')
        ->assertNoJavaScriptErrors();
});

it('lets RH add the end a day misses, saying beside the time why it refuses one, from a phone too', function (bool $dark, bool $mobile): void {
    [$url, $plant] = reportPanel();

    accessible(visitPage('attendance/report', "{$url}/attendance/report?center={$plant->id}", $dark, $mobile)
        ->click('Agregar salida')
        ->waitForText('¿Qué día salió?'), 1)
        ->fill('#end-time', '08:00')
        ->type('#end-note', 'Salió a las 18:00; olvidó marcar su salida.')
        ->click('button[type="submit"]:has-text("Agregar salida")')
        ->waitForText('Con esa hora el día queda en desorden')
        ->fill('#end-time', '18:00')
        ->click('button[type="submit"]:has-text("Agregar salida")')
        ->waitForText('Marca agregada')
        ->assertSee('marca agregada (fin 18:00')
        ->assertDontSee('Agregar salida')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(AttendanceMark::query()->where('type', MarkType::End)->whereNull('corrects_mark_id')->whereNotNull('corrected_by')->sole()->reason)->toBe('Salió a las 18:00; olvidó marcar su salida.');
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

it('lets RH correct a mark of a day with no request first, from a phone too', function (bool $dark, bool $mobile): void {
    [$url, $plant] = reportPanel();

    accessible(visitPage('attendance/report', "{$url}/attendance/report?center={$plant->id}", $dark, $mobile)
        ->click('Corregir')
        ->waitForText('¿Qué marca corriges?'), 1)
        ->fill('#mark-time', '07:30')
        ->type('#mark-note', 'Llegó a las 7:30; el lector de QR falló ese día.')
        ->click('Corregir marca')
        ->waitForText('Marca corregida')
        ->assertSee('hora corregida de 08:00 a 07:30')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(AttendanceMark::query()->whereNotNull('corrects_mark_id')->sole()->reason)->toBe('Llegó a las 7:30; el lector de QR falló ese día.');
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

/** The report with the worst rows a table has to hold: a week of vacations, and a night into Sunday with its long warning. */
function crowdedReportPanel(): string
{
    [$url, $plant] = reportPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    $monday = CarbonImmutable::now('America/Mexico_City')->startOfWeek()->subWeek();
    $carla = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Carla Domínguez Larguísimo Apellido', 'job_title' => 'Supervisora de producción']);
    LeaveSetting::factory()->create(['tenant_id' => $tenant->id]);
    LeaveRequest::factory()->approved()->create(['tenant_id' => $tenant->id, 'employee_id' => $carla->id, 'starts_on' => $monday->toDateString(), 'ends_on' => $monday->addDays(4)->toDateString(), 'working_days' => 5]);
    foreach ([[MarkType::Start, $monday->addDays(5)->setTime(22, 0)], [MarkType::End, $monday->addDays(6)->setTime(6, 0)]] as [$type, $at]) {
        AttendanceMark::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $carla->id, 'work_center_id' => $plant->id, 'type' => $type, 'marked_at' => $at->utc()]);
    }

    return "{$url}/attendance/report?center={$plant->id}";
}

it('reads a day away as its absence alone, with no empty columns around it', function (bool $mobile): void {
    $url = crowdedReportPanel();

    visitPage('attendance/report', $url, false, $mobile)
        ->assertSee('Vacaciones')
        ->assertScript('() => { const days = [...document.querySelectorAll("tbody tr")].filter((row) => row.innerText.includes("Vacaciones")); return days.length === 5 && days.every((row) => !/Sin horas|Sin notas|Pausas|—/.test(row.innerText)); }', true);
})->with(['desktop' => [false], 'phone' => [true]]);

it('fits the days in the window without scrolling sideways, whatever the sidebar leaves them', function (int $width): void {
    $url = crowdedReportPanel();

    visit($url)->resize($width, 900)
        ->assertSee('Carla Domínguez')
        ->assertScript('() => { const frame = document.querySelector(\'[data-slot="table-container"]\'); return frame.scrollWidth <= frame.clientWidth; }', true)
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        // A date never breaks into more than two lines.
        ->assertScript('() => [...document.querySelectorAll("tbody tr td:first-child")].filter((cell) => / de /.test(cell.innerText) && !cell.querySelector("div")).every((cell) => { const range = document.createRange(); range.selectNodeContents(cell); return new Set([...range.getClientRects()].map((rect) => Math.round(rect.top))).size <= 2; })', true)
        ->assertNoJavaScriptErrors();
})->with([375, 768, 1024, 1280, 1350, 2000]);

it('lets no date nor time of a day break when the table has room to spare, however long its notes', function (): void {
    visit(crowdedReportPanel())->resize(2000, 900)
        ->assertSee('Carla Domínguez')
        ->assertScript('() => [...document.querySelectorAll("tbody tr td:first-child:not(:has(div)), tbody tr td:nth-child(2):not([colspan]):not(:has(div)), tbody tr td:nth-child(4):not([colspan]):not(:has(div))")].every((cell) => getComputedStyle(cell).whiteSpace === "nowrap")', true);
});

it('shows a long warning of a person whole, not cut by its chip', function (int $width): void {
    visit(crowdedReportPanel())->resize($width, 900)
        ->assertSee('Trabajó en domingo')
        ->assertScript('() => [...document.querySelectorAll(\'tbody [data-slot="badge"]\')].every((badge) => badge.scrollHeight <= badge.clientHeight + 1 && badge.scrollWidth <= badge.clientWidth + 1)', true);
})->with([375, 1350]);

// CI draws the type a little wider than a Mac: the table needs air to spare, not a fit to the pixel.
it('leaves the days some room to spare beside the sidebar', function (): void {
    visit(crowdedReportPanel())->resize(1280, 900)
        ->assertSee('Carla Domínguez')
        ->assertScript('() => { const table = document.querySelector("main table"); const frame = table.parentElement.clientWidth; table.style.width = "1px"; return frame - table.scrollWidth >= 20; }', true);
});
