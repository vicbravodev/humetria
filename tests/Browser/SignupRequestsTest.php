<?php

declare(strict_types=1);

use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

it('says there is nothing to review when nobody has registered', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('organization/signup-requests', "{$url}/employees/signup-requests", $dark, $mobile)
        ->assertSee('Solicitudes de alta')
        ->assertSee('No hay solicitudes por revisar');
})->with($looks);

it('lists who registered, where, and what each one may repeat', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Apodaca']);
    $link = SignupLink::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    SignupRequest::factory()->create(['tenant_id' => $tenant->id, 'signup_link_id' => $link->id, 'name' => 'Ana López Garza']);
    SignupRequest::factory()->matching(SignupMatch::Possible)->create(['tenant_id' => $tenant->id, 'signup_link_id' => $link->id, 'name' => 'Juan Pérez Salinas']);

    visitPage('organization/signup-requests', "{$url}/employees/signup-requests", $dark, $mobile)
        ->assertSee('Ana López Garza')
        ->assertSee('Juan Pérez Salinas')
        ->assertSee('Planta Apodaca')
        ->assertSee('Sin avisos')
        ->assertSee('Puede estar repetido')
        ->assertSee('2 de 2 por revisar');
})->with($looks);

it('opens the review with what the person sent and what RH completes, without approving anything', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Apodaca']);
    $link = SignupLink::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    SignupRequest::factory()->create(['tenant_id' => $tenant->id, 'signup_link_id' => $link->id, 'name' => 'Ana López Garza', 'email' => null]);

    visitPage('organization/signup-requests', "{$url}/employees/signup-requests", $dark, $mobile)
        ->click('[aria-label="Revisar a Ana López Garza"]')
        ->assertSee('Revisar a Ana López Garza')
        ->assertSee('con el enlace de Planta Apodaca')
        ->assertSee('Lo que envió')
        ->assertSee('No lo dio')
        ->assertSee('Lo completas tú')
        ->assertSee('Aprobar e invitar')
        ->assertSee('Si la rechazas, no le avisamos.');

    expect(SignupRequest::query()->sole()->status->value)->toBe('pending');
})->with($looks);

it('ticks only the requests that need nothing from RH and offers to approve or reject them at once', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Apodaca']);
    $area = Area::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Producción']);
    $link = SignupLink::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'area_id' => $area->id]);
    $request = fn (array $attributes): SignupRequest => SignupRequest::factory()->create(['tenant_id' => $tenant->id, 'signup_link_id' => $link->id, 'job_title' => 'Operador', ...$attributes]);
    $request(['name' => 'Ana López Garza']);
    $request(['name' => 'Beto Ruiz Salas']);
    $request(['name' => 'Carla Díaz Treviño', 'job_title' => null]);

    visitPage('organization/signup-requests', "{$url}/employees/signup-requests", $dark, $mobile)
        ->click('[aria-label="Elegir todas"]')
        ->assertSee('2 seleccionadas')
        ->assertSee('Aprobar e invitar')
        ->assertSee('Rechazar')
        ->assertMissing('[aria-label="Elegir a Carla Díaz Treviño"]');

    expect(SignupRequest::query()->where('status', 'pending')->count())->toBe(3);
})->with($looks);
