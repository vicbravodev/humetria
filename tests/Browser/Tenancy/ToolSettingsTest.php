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

beforeEach(function (): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme Industrial', 'slug' => 'acme']);
    $this->actingAs(memberOf($tenant, TenantRole::Owner));
});

it('gathers the settings of a tool behind its «Ajustes» tab', function (bool $dark, bool $mobile): void {
    visitPage('tenancy/tool-settings', '/admin/acme/settings/tools/vacations', $dark, $mobile)
        ->assertSeeIn('[data-slot="page-tabs"] [aria-current="page"]', 'Ajustes')
        ->assertScript("() => document.querySelector('h1')?.textContent", 'Vacaciones')
        ->assertSee('Políticas')
        ->assertSee('Configuración')
        ->assertSee('Cargar saldos iniciales')
        ->assertSeeIn('nav[aria-label="Ruta"]', 'Vacaciones');
})->with($looks);

it('names the tool in the trail and keeps the tool lit in the menu on the settings it opens', function (): void {
    $lit = '() => [...document.querySelectorAll(\'[data-sidebar="sidebar"] [data-active="true"]\')].map((el) => el.textContent).join("|")';

    visit('/admin/acme/settings/tools/vacations')
        ->assertSeeIn('nav[aria-label="Ruta"]', 'Vacaciones')
        // Only the tool is lit: «Configuración», whose «Por herramienta» it hangs from, stays folded under «Empresa».
        ->assertScript('() => [...document.querySelectorAll(\'[data-sidebar="group-label"]\')].find((label) => label.textContent.includes("Empresa"))?.getAttribute("aria-expanded")', 'false')
        ->assertScript($lit, 'Vacaciones')
        ->click('main a[href$="/vacations/policies"]')
        ->assertScript(pathBecomes('/admin/acme/vacations/policies'), true)
        ->assertScript($lit, 'Vacaciones')
        ->assertNoJavaScriptErrors();
});
