<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\EmployeeFactory;

/** RH's panel with two centers in use: Planta Norte with its zone, Oficinas with none. */
function centersPanel(): string
{
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    $office = WorkCenter::factory()->for($tenant)->create(['name' => 'Oficinas']);
    EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $office->id]);
    AttendanceZone::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Nave 1']);

    return $url;
}

it('shows RH its centers with what each lacks before its people can mark', function (bool $dark, bool $mobile): void {
    $url = centersPanel();

    visitPage('attendance/centers', "{$url}/attendance/centers", $dark, $mobile)
        ->assertSee('Centros y zonas')
        ->assertSee('Planta Norte')
        ->assertSee('Oficinas')
        ->assertSee('Sin zonas')
        ->assertSee('Como la empresa')
        ->assertSee('QR y ubicación')
        ->assertSee('1 zona')
        ->assertSee('Ver su semana');
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('lists the centers as a table whose rows fit, without a side scroll, at 1024, 1350 and 2000 px', function (int $width): void {
    $url = centersPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    $field = WorkCenter::factory()->for($tenant)->create(['name' => 'Obra del libramiento poniente, frente norte y patio de maniobras']);
    EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $field->id]);
    AttendanceCenterMode::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $field->id, 'mode' => CenterMode::Field]);

    visit("{$url}/attendance/centers")->resize($width, 900)
        ->assertSee('En campo')
        ->assertSee('No necesita')
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript('() => [...document.querySelectorAll(\'[data-slot="table-container"]\')].every((box) => box.scrollWidth <= box.clientWidth)', true)
        ->click('[aria-label="Zonas y pantallas de Planta Norte"]')
        ->waitForText('Nave 1')
        ->assertPathBeginsWith("{$url}/attendance/centers/")
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with(['1024 px' => 1024, '1350 px' => 1350, '2000 px' => 2000]);

it('takes RH from a row to the week of that center, not to the center', function (): void {
    $url = centersPanel();

    visit("{$url}/attendance/centers")
        ->click('[aria-label="Ver la semana de Planta Norte"]')
        ->waitForText('Resumen')
        ->assertPathIs("{$url}/attendance")
        ->assertQueryStringHas('center', WorkCenter::query()->where('name', 'Planta Norte')->firstOrFail()->id)
        ->assertNoJavaScriptErrors();
});

it('says which centers mark by rules of their own, and what their rules ask for (criterio 4.1)', function (): void {
    $url = centersPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    App\Modules\Attendance\Models\AttendancePolicy::factory()->create(['tenant_id' => $tenant->id, 'centers_may_override' => true]);
    $plant = WorkCenter::query()->where('name', 'Planta Norte')->sole();
    AttendanceCenterMode::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'mode' => CenterMode::Company, 'require_qr_onsite' => false]);

    visitPage('attendance/centers', "{$url}/attendance/centers")
        ->assertSee('Reglas propias')
        ->assertSee('Solo ubicación · 1 regla propia')
        ->assertSee('Como la empresa');
});
