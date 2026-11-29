<?php

declare(strict_types=1);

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
        ->assertSee('Zonas y pantallas')
        ->assertSee('Ver su semana');
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);
