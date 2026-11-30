<?php

declare(strict_types=1);

use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

it('shows the owner a company with no brand yet, and the preview of its pages', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar']);
    test()->actingAs(ownerOf($tenant));

    visitPage('tenancy/brand', '/admin/acme/brand', $dark, $mobile)
        ->assertSee('Marca')
        ->assertSee('Sin logo')
        ->assertSee('Verde de Humetría')
        ->assertSee('Usar un color de acento propio')
        ->assertSee('Sello «hecho con humetría»')
        ->assertSee('Vista previa')
        ->assertSee('Lo invitamos a la evaluación NOM-035');
})->with($looks);

it('tells the owner what the palette did to its accent', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar', 'brand_color' => '#1f3a8a']);
    test()->actingAs(ownerOf($tenant));

    visitPage('tenancy/brand', '/admin/acme/brand', $dark, $mobile)
        ->assertSee('Color propio')
        ->assertSee('Tu color')
        ->assertSee('Cómo se verá')
        ->assertSee('En modo oscuro lo aclaramos a')
        ->assertSee('En modo claro se queda como lo elegiste.');
})->with($looks);

it('links «Marca» from the owner\'s Configuración only', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    test()->actingAs(memberOf($tenant, TenantRole::Owner));

    visit('/admin/acme')->click('Configuración')->click('Marca')->assertPathIs('/admin/acme/brand');

    test()->actingAs(memberOf($tenant, TenantRole::Hr));

    visit('/admin/acme')->assertDontSee('Marca');
});
