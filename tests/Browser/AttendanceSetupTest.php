<?php

declare(strict_types=1);

use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;

/** RH's panel with Planta Norte (a zone, no screen), Oficinas (nothing) and three people, none with a schedule or a phone. */
function setupPanel(): string
{
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $office = WorkCenter::factory()->for($tenant)->create(['name' => 'Oficinas']);
    AttendanceZone::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Nave 1', 'radius_m' => 80]);

    foreach ([[$plant, 'Ana López'], [$plant, 'Bob Díaz'], [$office, 'Elena Vega']] as [$center, $name]) {
        EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'name' => $name]);
    }

    return $url;
}

it('shows RH the five steps of the registro, what each lacks and how many days are left', function (bool $dark, bool $mobile): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 18:00:00', 'UTC'));
    $url = setupPanel();

    visitPage('attendance/setup', "{$url}/attendance/setup", $dark, $mobile)
        ->assertSee('Puesta en marcha')
        ->assertSee('Obligatorio desde el 1 de enero de 2027')
        ->assertSee('Faltan 54 días')
        ->assertSee('Un paso cuenta como listo cuando ya no impide que una marca valga o que el registro esté completo')
        ->assertSee('Centros listos')
        ->assertSee('Oficinas necesita zona y pantalla.')
        ->assertSee('Planta Norte necesita activar su pantalla QR.')
        ->assertSee('Ana López, Bob Díaz y Elena Vega no tienen horario')
        ->assertSee('Faltan 3 personas')
        ->assertSee('Hoy usas los valores de inicio')
        ->assertSee('Revisar política')
        ->assertSee('CURP de las personas')
        ->assertSee('0 de 3 personas tienen CURP. Faltan Ana López, Bob Díaz y Elena Vega.')
        ->assertSee('Pendiente · 0 de 3')
        ->assertSee('Capturar CURP');
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('takes RH from each step to the page where it is done', function (): void {
    $url = setupPanel();

    visit("{$url}/attendance/setup")
        ->click('Fijar 3 horarios')
        ->waitForText('Horarios')
        ->assertPathIs("{$url}/attendance/schedules")
        ->assertQueryStringHas('status', 'unscheduled')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
    visit("{$url}/attendance/setup")
        ->click('Terminar Oficinas')
        ->waitForText('Oficinas')
        ->assertSee('Este centro aún no tiene zonas')
        ->assertNoJavaScriptErrors();
});

it('lists the five steps with one primary button, the next one to do, and a done step opens its page to look it over, at 1350 and 2000 px', function (int $width): void {
    $url = setupPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();

    foreach (WorkCenter::query()->where('tenant_id', $tenant->id)->get() as $center) {
        AttendanceZone::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id]);
        KioskDevice::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'activated_at' => now(), 'last_seen_at' => now()]);
    }
    // A step whose button names a long center still fits its row, beside a readable sentence.
    $long = WorkCenter::factory()->for($tenant)->create(['name' => 'Obra del libramiento poniente, frente norte y patio de maniobras']);
    $fits = '() => [...document.querySelectorAll(\'ol[aria-label="Pasos de la puesta en marcha"] > li\')].every((row) => [...row.querySelectorAll("*")].every((box) => box.getBoundingClientRect().right <= row.getBoundingClientRect().right + 1) && row.querySelector("p").getBoundingClientRect().width >= 240)';

    visit("{$url}/attendance/setup")->resize($width, 900)
        ->assertSee('Terminar Obra del libramiento poniente')
        ->assertScript($fits, true);
    $long->forceDelete();

    visit("{$url}/attendance/setup")->resize($width, 900)
        ->assertSee('1 de 5 pasos listos')
        ->assertSee('Listo')
        ->assertSee('Falta')
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript('() => [...document.querySelectorAll(\'[data-slot="sidebar-inset"] [data-slot="button"].bg-primary\')].map((button) => button.textContent.trim())', ['Fijar 3 horarios'])
        ->click('Ver los centros')
        ->waitForText('Centros y zonas')
        ->assertPathIs("{$url}/attendance/centers")
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with(['1350 px' => 1350, '2000 px' => 2000]);
