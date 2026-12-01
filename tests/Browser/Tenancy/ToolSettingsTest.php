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

it('gathers the settings of a tool behind its «Ajustes»', function (bool $dark, bool $mobile): void {
    visitPage('tenancy/tool-settings', '/admin/acme/settings/tools/vacations', $dark, $mobile)
        ->assertSee('Ajustes de Vacaciones')
        ->assertSee('Políticas')
        ->assertSee('Configuración')
        ->assertSee('Cargar saldos iniciales')
        ->assertSeeIn('nav[aria-label="Ruta"]', 'Ajustes');
})->with($looks);

it('names the tool in the trail and keeps «Ajustes» lit on the settings it opens', function (): void {
    visit('/admin/acme/settings/tools/vacations')
        ->assertSeeIn('nav[aria-label="Ruta"]', 'Vacaciones')
        ->assertScript('() => document.querySelector(\'[data-sidebar="sidebar"] a[aria-current="page"]\')?.textContent', 'Ajustes')
        // Only the tool's «Ajustes» is lit: «Configuración», whose «Por herramienta» it hangs from, stays folded under «Empresa».
        ->assertScript('() => [...document.querySelectorAll(\'[data-sidebar="group-label"]\')].find((label) => label.textContent.includes("Empresa"))?.getAttribute("aria-expanded")', 'false')
        ->assertScript('() => [...document.querySelectorAll(\'[data-sidebar="sidebar"] [data-active="true"]\')].map((el) => el.textContent).join("|")', 'Ajustes')
        ->click('main a[href$="/vacations/policies"]')
        ->assertScript(pathBecomes('/admin/acme/vacations/policies'), true)
        ->assertScript('() => document.querySelector(\'[data-sidebar="sidebar"] a[aria-current="page"]\')?.textContent', 'Ajustes')
        ->assertNoJavaScriptErrors();
});
