<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\MexicanState;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Pest\Browser\Api\AwaitableWebpage;

require_once __DIR__.'/form-sheet-helpers.php';

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

it('invites a company without work centers to add the first one', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('tenancy/work-centers', "{$url}/work-centers", $dark, $mobile)
        ->assertSee('Aún no hay centros de trabajo')
        ->assertDontSee('Archivados');
})->with($looks);

it('lists the work centers with their address, and the archived ones apart', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Querétaro', 'street' => 'Av. 5 de Febrero', 'exterior_number' => '1200', 'interior_number' => null, 'neighborhood' => 'Zona Industrial', 'postal_code' => '76120', 'municipality' => 'Querétaro', 'state' => MexicanState::Queretaro]);
    WorkCenter::factory()->for($tenant)->archived()->create(['name' => 'Bodega Vieja']);

    visitPage('tenancy/work-centers', "{$url}/work-centers", $dark, $mobile)
        ->assertSee('Planta Querétaro')
        ->assertSee('Av. 5 de Febrero 1200, col. Zona Industrial, C.P. 76120, Querétaro, Querétaro')
        // The zone its day is measured in, always in view.
        ->assertSee('Hora del Centro')
        ->assertDontSee('Bodega Vieja');

    visitPage('tenancy/work-centers', "{$url}/work-centers", $dark, $mobile, fn (AwaitableWebpage $page) => $page
        ->click('a[href$="archived=1"]')
        ->assertScript(pathBecomes('/admin/acme/work-centers'), true)
        ->assertPathIs('/admin/acme/work-centers'))
        ->assertSee('Bodega Vieja')
        ->assertSeeIn('[data-slot="table"] tbody', 'Bodega Vieja')
        ->assertMissing('article')
        ->assertDontSee('Planta Querétaro');
})->with($looks);

it('finds a work center by typing part of its name, and says when none matches', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    WorkCenter::factory()->for(acme())->create(['name' => 'Planta Querétaro']);
    WorkCenter::factory()->for(acme())->create(['name' => 'Bodega Sur']);

    visitPage('tenancy/work-centers', "{$url}/work-centers", $dark, $mobile, fn (AwaitableWebpage $page) => $page
        ->type('input[type="search"]', 'queretaro')
        ->assertDontSee('Bodega Sur')
        ->assertQueryStringHas('q', 'queretaro'))
        ->assertSee('Planta Querétaro');

    visitPage('tenancy/work-centers', "{$url}/work-centers?q=zzz", $dark, $mobile)
        ->assertSee('Ningún centro coincide con «zzz»')
        ->assertValue('input[type="search"]', 'zzz');
})->with($looks);

it('reaches the work centers from the sidebar', function (): void {
    $url = signInToPanel();

    visit($url)
        ->click('[data-sidebar="group-label"] >> text=Empresa')
        ->click('[data-sidebar="sidebar"] >> text=Centros de trabajo')
        ->assertScript(pathBecomes('/admin/acme/work-centers'), true)
        ->assertPathIs('/admin/acme/work-centers')
        ->assertSee('Aún no hay centros de trabajo');
});

function acme(): Tenant
{
    return Tenant::query()->where('slug', 'acme')->sole();
}

const STATE_SEARCH = '[role="combobox"][aria-controls="work-center-state-options"]';

it('adds a work center from the dialog, finding its state by typing it without accents', function (): void {
    $url = signInToPanel();

    visit("{$url}/work-centers")
        ->click('Dar de alta centro')
        ->type('name', 'Planta Querétaro')
        ->type('street', 'Av. 5 de Febrero')
        ->type('exterior_number', '1200')
        ->type('neighborhood', 'Zona Industrial')
        ->type('postal_code', '76120')
        ->type('municipality', 'Querétaro')
        ->click('#work-center-state')
        ->type(STATE_SEARCH, 'queretaro')
        ->assertCount('#work-center-state-options [role="option"]', 1)
        ->keys(STATE_SEARCH, 'Enter')
        ->assertSeeIn('#work-center-state', 'Querétaro')
        ->type('main_activity', 'Manufactura de autopartes')
        ->press('Dar de alta')
        ->assertSee('Centro de trabajo dado de alta.')
        ->assertSee('Av. 5 de Febrero 1200, col. Zona Industrial, C.P. 76120, Querétaro, Querétaro')
        ->assertNoJavaScriptErrors();

    workIn(acme());

    expect(WorkCenter::query()->sole()->state)->toBe(MexicanState::Queretaro);
});

it('shows the zone the address gives before saving, and lets it be changed', function (): void {
    $url = signInToPanel();

    visit("{$url}/work-centers")
        ->click('Dar de alta centro')
        ->assertSee('Hora del Centro')
        ->type('name', 'Planta Tijuana')
        ->type('street', 'Blvd. Agua Caliente')
        ->type('exterior_number', '10')
        ->type('neighborhood', 'Centro')
        ->type('postal_code', '22000')
        ->type('municipality', 'Tijuana')
        ->click('#work-center-state')
        ->type(STATE_SEARCH, 'baja california')
        ->keys(STATE_SEARCH, 'Enter')
        ->assertSee('Hora del Noroeste')
        ->type('main_activity', 'Ensamble')
        ->press('Cambiar')
        ->assertSeeIn('#work-center-timezone', 'Tijuana')
        ->press('Dar de alta')
        ->assertSee('Centro de trabajo dado de alta.')
        ->assertNoJavaScriptErrors();

    workIn(acme());

    expect(WorkCenter::query()->sole()->timezone)->toBe('America/Tijuana');
});

it('shows what is wrong in the dialog and keeps it open', function (): void {
    $url = signInToPanel();
    WorkCenter::factory()->for(acme())->create(['name' => 'Planta Querétaro']);

    visit("{$url}/work-centers")
        ->click('Dar de alta centro')
        ->type('name', 'planta querétaro')
        ->type('postal_code', '761')
        ->press('Dar de alta')
        ->assertSee('Ya hay un centro de trabajo con este nombre.')
        ->assertSee('Escribe un código postal de 5 dígitos.')
        ->assertSee('El campo estado es obligatorio.')
        ->assertNoJavaScriptErrors();
});

it('passes the accessibility and CSP checks with the dialog open', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('tenancy/work-centers', "{$url}/work-centers", $dark, $mobile, fn (AwaitableWebpage $page) => $page
        ->click('Dar de alta centro')
        ->assertSee('Actividad principal'));
})->with($looks);

it('adds and edits a work center in the side panel, the whole width of a phone', function (bool $mobile): void {
    $url = signInToPanel();
    WorkCenter::factory()->for(acme())->create(['name' => 'Planta Querétaro']);
    $open = fn (): AwaitableWebpage => ($mobile ? visit("{$url}/work-centers")->on()->mobile() : visit("{$url}/work-centers"))->assertNoJavaScriptErrors();

    assertFormSheet($open()->click('Dar de alta centro'), $mobile);
    assertFormSheet($open()->click('@work-center-actions')->click('Editar'), $mobile);
})->with(['desktop' => false, 'mobile' => true]);

it('moves through the states with the arrows and says when none matches', function (): void {
    $url = signInToPanel();

    visit("{$url}/work-centers")
        ->click('Dar de alta centro')
        ->click('#work-center-state')
        ->assertCount('#work-center-state-options [role="option"]', 32)
        ->type(STATE_SEARCH, 'baja')
        ->keys(STATE_SEARCH, ['ArrowDown', 'Enter'])
        ->assertSeeIn('#work-center-state', 'Baja California Sur')
        ->click('#work-center-state')
        ->type(STATE_SEARCH, 'zzz')
        ->assertSee('Sin resultados')
        ->assertNoJavaScriptErrors();
});

it('passes the accessibility and CSP checks with the state search open', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('tenancy/work-centers', "{$url}/work-centers", $dark, $mobile, fn (AwaitableWebpage $page) => $page
        ->click('Dar de alta centro')
        ->click('#work-center-state')
        ->type(STATE_SEARCH, 'mex'));
})->with($looks);

it('edits a work center from its row', function (): void {
    $url = signInToPanel();
    WorkCenter::factory()->for(acme())->create(['name' => 'Planta Querétaro', 'state' => MexicanState::Queretaro]);

    visit("{$url}/work-centers")
        ->click('@work-center-actions')->click('Editar')
        ->assertSee('Editar centro de trabajo')
        ->assertValue('name', 'Planta Querétaro')
        ->assertSeeIn('#work-center-state', 'Querétaro')
        ->type('name', 'Planta El Marqués')
        ->press('Guardar')
        ->assertSee('Centro de trabajo actualizado.')
        ->assertSee('Planta El Marqués')
        ->assertNoJavaScriptErrors();
});

it('passes the accessibility and CSP checks with the edit dialog and the menu open', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    WorkCenter::factory()->for(acme())->create();

    visitPage('tenancy/work-centers', "{$url}/work-centers", $dark, $mobile, fn (AwaitableWebpage $page) => $page
        ->click('@work-center-actions')->click('Editar')
        ->assertSee('Editar centro de trabajo'));
})->with($looks);

it('archives a work center after confirming, and restores it from the archive', function (): void {
    $url = signInToPanel();
    WorkCenter::factory()->for(acme())->create(['name' => 'Bodega Norte']);

    visit("{$url}/work-centers")
        ->click('@work-center-actions')->click('Archivar')
        ->assertSee('¿Archivar Bodega Norte?')
        ->press('Archivar')
        ->assertSee('Centro de trabajo archivado.')
        ->assertSee('Aún no hay centros de trabajo')
        ->click('a[href$="archived=1"]')
        ->assertSee('Bodega Norte')
        ->click('@work-center-actions')->click('Restaurar')
        ->assertSee('Centro de trabajo restaurado.')
        ->assertSee('Bodega Norte')
        ->assertDontSee('Archivados')
        ->assertNoJavaScriptErrors();
});

it('points a company without work centers from its panel to them', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('dashboard', $url, $dark, $mobile)
        ->assertSeeIn('[data-slot="empty-state"] h2', 'Empieza por tu primer centro de trabajo')
        ->click('Agregar centro')
        ->assertScript(pathBecomes('/admin/acme/work-centers'), true)
        ->assertPathIs('/admin/acme/work-centers');
})->with($looks);

it('shows a viewer the work centers with nothing to change', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Querétaro']);
    $this->actingAs(memberOf($tenant, TenantRole::Viewer));

    visitPage('tenancy/work-centers', '/admin/acme/work-centers', $dark, $mobile)
        ->assertSee('Planta Querétaro')
        ->assertDontSee('Dar de alta centro')
        ->assertMissing('@work-center-actions');
})->with($looks);

it('shows how many people each work center has and which NOM-035 guides apply', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = acme();
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Querétaro']);
    WorkCenter::factory()->for($tenant)->create(['name' => 'Bodega Sur']);
    Employee::factory()->count(16)->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

    visitPage('tenancy/work-centers', "{$url}/work-centers", $dark, $mobile)
        ->assertSeeIn('article:has(h2:text-is("Planta Querétaro")) dl', '16')
        ->assertSeeIn('article:has(h2:text-is("Planta Querétaro")) dl', 'I y II')
        ->assertSeeIn('article:has(h2:text-is("Planta Querétaro"))', 'Sin evaluar')
        ->assertSeeIn('article:has(h2:text-is("Bodega Sur"))', 'Sin personal')
        ->assertSeeIn('article:has(h2:text-is("Bodega Sur")) a[href*="/employees/import?center="]', 'Cargar personas')
        ->assertSeeIn('article:has(h2:text-is("Planta Querétaro")) a[aria-label^="Ver personas"]', 'Ver personas');
})->with($looks);

it('takes a center with nobody to the page that loads people', function (): void {
    $url = signInToPanel();
    WorkCenter::factory()->for(acme())->create(['name' => 'Bodega Sur']);

    visit("{$url}/work-centers")
        ->click('Cargar personas')
        ->assertPathContains('/employees/import')
        ->assertSee('Las filas que dejen vacío el centro de trabajo se cargan en Bodega Sur.')
        ->assertNoJavaScriptErrors();
});
