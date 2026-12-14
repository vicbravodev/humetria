<?php

declare(strict_types=1);

use App\Modules\Organization\Models\SignupLink;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

it('invites a company without links to create the first one', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('organization/signup-links', "{$url}/employees/signup-links", $dark, $mobile)
        ->assertSee('Aún no hay enlaces de alta')
        ->assertSee('Crear enlace');
})->with($looks);

it('lists the live links with their state, keyword and last day', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Escobedo']);
    $office = WorkCenter::factory()->for($tenant)->create(['name' => 'Oficinas Monterrey']);
    SignupLink::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'keyword' => 'LOBO']);
    SignupLink::factory()->paused()->create(['tenant_id' => $tenant->id, 'work_center_id' => $office->id]);

    visitPage('organization/signup-links', "{$url}/employees/signup-links", $dark, $mobile)
        ->assertSee('Planta Escobedo')
        ->assertSee('LOBO')
        ->assertSee('Activo')
        ->assertSee('Oficinas Monterrey')
        ->assertSee('Pausado')
        ->assertSee('Nada por revisar');
})->with($looks);

it('shows the poster of a link, ready to print, with its center and its QR', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Apodaca']);
    $link = SignupLink::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

    visitPage('organization/signup-poster', "{$url}/employees/signup-links/{$link->id}/poster", $dark, $mobile)
        ->assertSee('Cartel para imprimir')
        ->assertSee('¿Trabaja en Planta Apodaca?')
        ->assertSee('Imprimir cartel')
        ->assertSee('Copiar enlace');
})->with($looks);
