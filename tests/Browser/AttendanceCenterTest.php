<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/poster-helpers.php';

/** RH's panel with Planta Norte, two people working there and, when asked, its Nave 1 zone. */
function centerPanel(bool $withZone = true, TenantRole $role = TenantRole::Owner): array
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    TenantMembership::factory()->for($tenant)->for($user)->role($role)->create();
    test()->actingAs($user);
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte', 'main_activity' => 'Manufactura de autopartes']);
    EmployeeFactory::new()->count(2)->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

    if ($withZone) {
        AttendanceZone::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Nave 1', 'latitude' => 19.432712, 'longitude' => -99.133298, 'radius_m' => 80]);
    }

    return ["/admin/acme/attendance/centers/{$plant->id}", $plant];
}

it('shows RH a center with its zones and where each is', function (bool $dark, bool $mobile): void {
    [$url] = centerPanel();

    visitPage('attendance/center', $url, $dark, $mobile)
        ->assertSee('Planta Norte')
        ->assertSee('Falta pantalla QR')
        ->assertSee('0 pantallas activas')
        ->assertSee('2 personas')
        ->assertSee('Nave 1')
        ->assertSee('80 m')
        ->assertSee('19.432712, -99.133298')
        ->assertSee('Agregar zona')
        ->assertSee('Menor que la precisión');
})->with([
    'light, desktop' => [false, false],
    'dark, desktop' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('shows who marked at a center today on a visit, with their own center and since when, and takes RH to their page (criterio 4.2)', function (bool $dark, bool $mobile): void {
    [$url, $plant] = centerPanel();
    $offices = WorkCenter::factory()->create(['tenant_id' => $plant->tenant_id, 'name' => 'Oficinas Tijuana']);
    $luis = EmployeeFactory::new()->create(['tenant_id' => $plant->tenant_id, 'work_center_id' => $offices->id, 'name' => 'Luis Mena']);
    App\Modules\Attendance\Models\AttendancePersonCenter::factory()->create(['tenant_id' => $plant->tenant_id, 'employee_id' => $luis->id, 'work_center_id' => $plant->id]);
    App\Modules\Attendance\Models\AttendanceMark::factory()->create([
        'tenant_id' => $plant->tenant_id, 'employee_id' => $luis->id, 'work_center_id' => $offices->id, 'type' => App\Modules\Attendance\Enums\MarkType::Start,
        'marked_at' => now()->subMinute(), 'visit_center_id' => $plant->id,
    ]);

    visitPage('attendance/center', $url, $dark, $mobile)
        ->assertSee('Hoy de visita')
        ->assertSee('1 persona de otro centro puede marcar aquí con las reglas de este centro; su semana va en el reporte de su centro.')
        ->assertSee('Oficinas Tijuana')
        ->click('Luis Mena')
        ->waitForText('Últimas semanas')
        ->assertNoJavaScriptErrors();
})->with(['light, desktop' => [false, false], 'dark, phone' => [true, true]]);

it('lets RH put a center without zones nor screens in the field, on the phone', function (bool $dark): void {
    [$url, $plant] = centerPanel(withZone: false);

    visitPage('attendance/center', $url, $dark, mobile: true)
        ->assertSee('Cómo marcan aquí')
        ->assertSee('Sin zonas')
        ->radio('mode', 'field')
        ->waitForText('Este centro marca en campo desde la siguiente marca.')
        ->assertSee('En campo: cada persona marca desde su celular donde esté.')
        ->assertDontSee('Sin zonas')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(AttendanceCenterMode::query()->where('work_center_id', $plant->id)->sole()->mode)->toBe(CenterMode::Field);
})->with(['light' => false, 'dark' => true]);

it('shows RH the zones on the street map, each circle with its name, and lets them touch it to see whether a mark there would count', function (bool $dark, bool $mobile): void {
    [$url] = centerPanel();
    $zones = 'section[aria-labelledby="zonas"]';

    // The map fits its only zone, so its middle is the zone's center.
    $page = visitPage('attendance/center', $url, $dark, $mobile)
        ->assertSee('Toca cualquier punto del mapa')
        ->assertScript(eventually("() => document.querySelectorAll('{$zones} img.leaflet-tile').length > 0"), true)
        ->assertScript("() => document.querySelectorAll('{$zones} path.leaflet-interactive').length", 1)
        ->assertScript("() => document.querySelector('{$zones} .leaflet-tooltip')?.textContent", 'Nave 1')
        ->click('[aria-label^="Mapa de las zonas"]')
        ->waitForText('Dentro de Nave 1')
        ->assertSee('Aquí una marca se acepta')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    accessible($page, 1);
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

it('shows a viewer no map, since where the zones are is for whoever may change them', function (): void {
    [$url] = centerPanel(role: TenantRole::Viewer);

    visit($url)->assertSee('Nave 1')->assertDontSee('Toca cualquier punto del mapa');
});

it('flags a center without zones with the next step', function (bool $dark): void {
    [$url] = centerPanel(withZone: false);

    visitPage('attendance/center', $url, $dark)
        ->assertSee('Sin zonas')
        ->assertSee('Este centro aún no tiene zonas')
        ->assertSee('Agregar zona')
        ->assertSee('Cambiar política')
        ->assertAttributeContains('a:has-text("Cambiar política")', 'href', '/attendance/policy');
})->with(['light' => [false], 'dark' => [true]]);

it('shows a viewer the zones without where they are, nor a way to change them', function (): void {
    [$url] = centerPanel(role: TenantRole::Viewer);

    visitPage('attendance/center', $url)
        ->assertSee('Nave 1')
        ->assertSee('Solo lectura')
        ->assertSee('Tu rol puede ver esta pantalla, pero no modificar nada. Pide al dueño o a RH que te den permiso de edición.')
        ->assertDontSee('19.432712')
        ->assertDontSee('Agregar zona')
        ->assertDontSee('Cambiar');
});

it('lets RH add a zone where they stand', function (): void {
    [$url, $plant] = centerPanel(withZone: false);
    $page = visit($url)->assertSee('Planta Norte');
    standingAt($page, 19.4401, -99.2011, 12);

    $page->click('Agregar zona')
        ->fill('name', 'Patio de carga')
        ->click('Usar mi ubicación actual')
        ->waitForText('Tu ubicación tiene una precisión de ±12 m.')
        ->assertValue('latitude', '19.440100')
        ->assertValue('longitude', '-99.201100')
        ->fill('radius_m', '120')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Zona guardada')
        ->assertSee('Patio de carga')
        ->assertSee('120 m')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(AttendanceZone::query()->sole())->work_center_id->toBe($plant->id)->latitude->toBe(19.4401)->radius_m->toBe(120);
});

it('lets RH place a zone on the map: the coordinates move the circle, a touch moves the center', function (bool $dark, bool $mobile): void {
    [$url] = centerPanel(withZone: false);
    $circle = '() => document.querySelectorAll(\'[role="dialog"] path.leaflet-interactive\').length';

    $page = visitPage('attendance/center', $url, $dark, $mobile)
        ->click('Agregar zona')
        ->assertVisible('[aria-label^="Mapa de la zona"]')
        ->assertScript($circle, 0)
        ->fill('latitude', '19.4326')
        ->fill('longitude', '-99.1332')
        ->assertScript($circle, 1)
        // From the whole country down to the street of the zone.
        ->assertScript('() => Array.from(document.querySelectorAll(\'[role="dialog"] img.leaflet-tile\')).some((tile) => tile.src.includes("/17/"))', true)
        ->click('[aria-label^="Mapa de la zona"]')
        ->assertScript('() => document.querySelector(\'[name="latitude"]\').value !== "19.4326"', true)
        ->assertScript('() => /^-?\\d+\\.\\d{6}$/.test(document.querySelector(\'[name="longitude"]\').value)', true)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    accessible($page, 1);
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

it('lets RH find the place by its address and save the zone there', function (): void {
    [$url, $plant] = centerPanel(withZone: false);
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([
        ['display_name' => 'Avenida Industrial 45, Querétaro, México', 'lat' => '20.5888184', 'lon' => '-100.3898881'],
    ])]);

    visit($url)
        ->click('Agregar zona')
        ->fill('name', 'Planta Querétaro')
        ->fill('[aria-label="Buscar una dirección"]', 'Avenida Industrial 45')
        ->keys('[aria-label="Buscar una dirección"]', 'Enter')
        ->waitForText('Avenida Industrial 45, Querétaro, México')
        ->click('[role="dialog"] li button')
        ->assertValue('latitude', '20.588818')
        ->assertValue('longitude', '-100.389888')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Zona guardada')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(AttendanceZone::query()->sole())->work_center_id->toBe($plant->id)->latitude->toBe(20.588818);
});

it('opens the map of a new zone on the address of the center, without placing the zone there', function (): void {
    [$url] = centerPanel(withZone: false);
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([
        ['display_name' => 'Reforma 222, Ciudad de México', 'lat' => '19.4326', 'lon' => '-99.1332'],
    ])]);

    visit($url)
        ->click('Agregar zona')
        ->assertVisible('[aria-label^="Mapa de la zona"]')
        // The street of the center, with no circle: the zone is still RH's to place.
        ->assertScript(eventually('() => Array.from(document.querySelectorAll(\'[role="dialog"] img.leaflet-tile\')).some((tile) => tile.src.includes("/17/"))'), true)
        ->assertScript('() => document.querySelectorAll(\'[role="dialog"] path.leaflet-interactive\').length', 0)
        ->assertValue('latitude', '')
        ->assertDontSee('No pudimos buscar la dirección')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('keeps the map of a new zone on all of Mexico, with no error, when the address of the center is not found or the search is down', function (int $status): void {
    [$url] = centerPanel(withZone: false);
    Http::fake(['nominatim.openstreetmap.org/*' => $status === 200 ? Http::response([]) : Http::response('', $status)]);

    visit($url)
        ->click('Agregar zona')
        ->assertVisible('[aria-label^="Mapa de la zona"]')
        ->assertScript(eventually('() => Array.from(document.querySelectorAll(\'[role="dialog"] img.leaflet-tile\')).some((tile) => tile.src.includes("/5/"))'), true)
        ->assertDontSee('No pudimos buscar la dirección')
        ->assertDontSee('No encontramos esa dirección')
        ->assertNoJavaScriptErrors();
})->with(['not found' => 200, 'search down' => 503]);

it('opens the map of a new zone on the city of the center when its street is not found, not on all of Mexico', function (): void {
    [$url] = centerPanel(withZone: false);
    Http::fake(['nominatim.openstreetmap.org/*' => Http::sequence()->push([])->push([
        ['display_name' => 'Cuauhtémoc, Ciudad de México', 'lat' => '19.4326', 'lon' => '-99.1332'],
    ])]);

    visit($url)
        ->click('Agregar zona')
        ->assertVisible('[aria-label^="Mapa de la zona"]')
        ->assertScript(eventually('() => Array.from(document.querySelectorAll(\'[role="dialog"] img.leaflet-tile\')).some((tile) => tile.src.includes("/12/"))'), true)
        ->assertScript('() => document.querySelectorAll(\'[role="dialog"] path.leaflet-interactive\').length', 0)
        ->assertNoJavaScriptErrors();
});

it('asks RH to confirm a center touched on a map zoomed far out, and not one typed or touched up close', function (): void {
    [$url, $plant] = centerPanel(withZone: false);
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);
    $blocked = '() => document.querySelector(\'[role="dialog"] button[type="submit"]\').disabled';

    visit($url)
        ->click('Agregar zona')
        ->fill('name', 'Patio')
        ->click('[aria-label^="Mapa de la zona"]')
        ->assertSee('Pusiste el centro con el mapa muy alejado')
        ->assertScript($blocked, true)
        ->click('#zone-far-confirm')
        ->assertScript($blocked, false)
        // Typing the coordinates is precise: nothing to confirm.
        ->fill('latitude', '19.4326')
        ->assertDontSee('Pusiste el centro con el mapa muy alejado')
        ->assertScript($blocked, false)
        ->fill('longitude', '-99.1332')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Zona guardada')
        ->assertNoJavaScriptErrors();

    expect(AttendanceZone::query()->sole()->work_center_id)->toBe($plant->id);
});

it('tells RH the search is down and to use the map instead', function (): void {
    [$url] = centerPanel(withZone: false);
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response('', 503)]);

    visit($url)
        ->click('Agregar zona')
        ->fill('[aria-label="Buscar una dirección"]', 'Avenida Industrial 45')
        ->click('[aria-label="Buscar dirección"]')
        ->waitForText('No pudimos buscar la dirección. Toca el mapa o usa tu ubicación.')
        ->assertNoJavaScriptErrors();
});

it('tells RH why the browser gave no location, keeping the fields to type', function (): void {
    [$url] = centerPanel(withZone: false);

    visit($url)
        ->click('Agregar zona')
        ->click('Usar mi ubicación actual')
        ->waitForText('Tu navegador no dio permiso de usar tu ubicación')
        ->fill('name', 'Oficina')
        ->fill('latitude', '19.5')
        ->fill('longitude', '-99.1')
        ->fill('radius_m', '5')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('El campo radio debe estar entre 10 y 5000.')
        ->assertNoJavaScriptErrors();

    expect(AttendanceZone::query()->count())->toBe(0);
});

it('lets RH change a zone', function (): void {
    [$url] = centerPanel();

    visit($url)
        ->click('[aria-label="Cambiar Nave 1"]')
        ->assertValue('latitude', '19.432712')
        ->fill('name', 'Nave 1 y patio')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Zona guardada')
        ->assertSee('Nave 1 y patio')
        ->assertNoJavaScriptErrors();

    expect(AttendanceZone::query()->sole()->name)->toBe('Nave 1 y patio');
});

it('reads where RH stands on a center opened from the list of centers, whose own document allows it', function (): void {
    centerPanel(withZone: false);
    $page = visit('/admin/acme/attendance/centers')->assertSee('Centros y zonas');
    standingAt($page, 19.4401, -99.2011, 8);

    $page->click('[aria-label="Zonas y pantallas de Planta Norte"]')
        ->waitForText('Este centro aún no tiene zonas')
        ->click('Agregar zona')
        ->click('Usar mi ubicación actual')
        ->waitForText('Tu ubicación tiene una precisión de ±8 m.')
        ->assertValue('latitude', '19.440100')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('lets RH issue a screen with its name, take it to the tablet once, issue it again, rename it and revoke it', function (bool $dark): void {
    [$url, $plant] = centerPanel();

    $page = accessible(visitPage('attendance/center', $url, $dark)
        ->assertSee('Sin pantallas del QR')
        ->click('Emitir pantalla')
        ->waitForText('Emitir una pantalla del QR')
        ->type('#screen-name', 'Comedor')
        ->click('[role="dialog"] button[type="submit"]')
        // The same moment: how to take it to the tablet, once.
        ->waitForText('Abre «Comedor» en la tableta')
        ->assertSee('Con la cámara de la tableta')
        ->assertSee('Sin cámara: escribe este código')
        ->assertSee('Vence en 10 min o al usarse.')
        ->assertSee('su vista previa lo abre y lo gasta')
        ->assertPresent('[role="dialog"] img[alt="Código QR del enlace de «Comedor»"]')
        ->assertScript('() => /^\\d{3} \\d{3}$/.test(document.querySelector(\'[data-slot="kiosk-activation-code"]\').textContent)', true)
        ->assertScript('() => document.querySelector(\'[data-slot="kiosk-code-address"]\').textContent.endsWith("/a/acme/screen")', true)
        // The address to type breaks only after a slash, never in the middle of a word, as on the poster.
        ->assertScript(posterAddressIsWhole('kiosk-code-address'), true)
        ->assertScript(settled(), true), 1);
    expect(KioskDevice::query()->sole())->work_center_id->toBe($plant->id)->name->toBe('Comedor');

    $page->click('Listo')
        ->assertSee('Emitida, sin activar')
        ->assertSee('Aún no muestra el código');
    openPath($page, $url)
        ->assertDontSee('Abre «Comedor» en la tableta')
        ->click('[aria-label="Acciones de «Comedor»"]')
        ->click('Volver a emitir')
        ->click('[role="alertdialog"] button[type="submit"], [role="dialog"] button[type="submit"]')
        ->waitForText('Abre «Comedor» en la tableta');
    openPath($page, $url)
        ->click('[aria-label="Acciones de «Comedor»"]')
        ->click('Editar')
        ->waitForText('Editar «Comedor»')
        ->clear('#screen-name')
        ->type('#screen-name', 'Andén de carga')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Pantalla renombrada')
        ->click('[aria-label="Acciones de «Andén de carga»"]')
        ->click('Revocar')
        ->waitForText('¿Revocar «Andén de carga»?')
        ->click('[role="alertdialog"] button[type="submit"], [role="dialog"] button[type="submit"]')
        ->waitForText('Pantalla revocada')
        ->assertSee('Revocada el')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
    expect(KioskDevice::query()->sole())->revoked_at->not->toBeNull()->name->toBe('Andén de carga');
})->with(['light' => [false], 'dark' => [true]]);

it('lets RH allow a screen to take marks with a badge and a PIN when issuing it, see it in the list, and turn it off (criterio 4.2)', function (bool $dark, bool $mobile): void {
    [$url, $plant] = centerPanel();

    $page = visitPage('attendance/center', $url, $dark, $mobile)
        ->click('Emitir pantalla')
        ->waitForText('Emitir una pantalla del QR')
        ->assertSee('Permitir marcar aquí con gafete y PIN')
        ->assertScript('() => document.querySelector(\'[role="dialog"] [role="switch"]\').getAttribute("aria-checked")', 'false')
        ->type('#screen-name', 'Comedor')
        ->click('[role="dialog"] [role="switch"]')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Abre «Comedor» en la tableta')
        ->click('Listo')
        ->assertSee('Marca con gafete y PIN')
        // The dialog is still fading out: axe judges colors as painted.
        ->assertScript(settled(), true);
    expect(KioskDevice::query()->sole()->may_punch)->toBeTrue();
    accessible($page, 1);

    $page->click('[aria-label="Acciones de «Comedor»"]')
        ->click('Editar')
        ->waitForText('Editar «Comedor»')
        ->assertScript('() => document.querySelector(\'[role="dialog"] [role="switch"]\').getAttribute("aria-checked")', 'true')
        ->click('[role="dialog"] [role="switch"]')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('«Comedor» ya no toma marcas con gafete y PIN.')
        ->assertDontSee('Marca con gafete y PIN')
        ->assertDontSee('Pantalla renombrada')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
    expect(KioskDevice::query()->sole())->may_punch->toBeFalse()->name->toBe('Comedor');
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

it('shows the screens of a center in use, with when each was last seen', function (bool $mobile): void {
    [$url, $plant] = centerPanel();
    KioskDevice::factory()->create(['tenant_id' => $plant->tenant_id, 'work_center_id' => $plant->id, 'activated_at' => now(), 'last_seen_at' => now()]);

    visitPage('attendance/center', $url, mobile: $mobile)
        ->assertSee('Entrada principal')
        ->assertSee('Activa')
        ->assertSee('Vista el')
        ->click('[aria-label="Acciones de «Entrada principal»"]')
        ->assertSee('Editar')
        ->assertSee('Revocar')
        ->assertDontSee('Volver a emitir');
})->with(['desktop' => [false], 'phone' => [true]]);

it('gives the list of screens the card\'s whole width when no screen waits for its tablet, at 1350 px', function (): void {
    [$url, $plant] = centerPanel();
    KioskDevice::factory()->create(['tenant_id' => $plant->tenant_id, 'work_center_id' => $plant->id, 'name' => 'Entrada principal', 'activated_at' => now(), 'last_seen_at' => now()]);

    // No steps beside it: the table starts at the card's left, not halfway with a hole before it.
    resizeTo(visitPage('attendance/center', $url)->assertSee('Entrada principal'), 1350)
        ->assertScript('() => { const card = document.querySelector("section[aria-labelledby=pantallas]").getBoundingClientRect(); const table = document.querySelector("section[aria-labelledby=pantallas] table").getBoundingClientRect(); return table.left - card.left < 40 && card.right - table.right < 40; }', true);
});

it('keeps the menu of each screen on its row, beside its name, on a phone', function (bool $dark): void {
    [$url, $plant] = centerPanel();
    KioskDevice::factory()->create(['tenant_id' => $plant->tenant_id, 'work_center_id' => $plant->id, 'name' => 'Acceso principal', 'activated_at' => now(), 'last_seen_at' => now()]);

    visitPage('attendance/center', $url, $dark, true)
        ->assertSee('Acceso principal')
        ->assertScript('() => { const menu = document.querySelector(\'[aria-label="Acciones de «Acceso principal»"]\').getBoundingClientRect(); const name = [...document.querySelectorAll("td span")].find((span) => span.textContent === "Acceso principal").getBoundingClientRect(); return menu.top < name.bottom && menu.left > name.right; }', true);
})->with(['light' => [false], 'dark' => [true]]);

it('warns before revoking the only screen that shows the code, and not when another does', function (): void {
    [$url, $plant] = centerPanel();
    $screen = fn (string $name) => KioskDevice::factory()->create(['tenant_id' => $plant->tenant_id, 'work_center_id' => $plant->id, 'name' => $name, 'activated_at' => now(), 'last_seen_at' => now()]);
    $screen('Entrada principal');

    visit($url)
        ->click('[aria-label="Acciones de «Entrada principal»"]')
        ->click('Revocar')
        ->assertSee('Es la única pantalla activa de este centro')
        ->assertSee('nadie podrá marcar con el QR en el sitio hasta que active otra');

    $screen('Comedor');

    visit($url)
        ->click('[aria-label="Acciones de «Entrada principal»"]')
        ->click('Revocar')
        ->assertSee('Dejará de mostrar el código de inmediato.')
        ->assertDontSee('Es la única pantalla activa de este centro');
});

it('lays out a center with its zones and map, its rules and its screens across the page, with no dead space and no side scroll, at 1350 and 2000 px', function (int $width): void {
    [$url, $plant] = centerPanel();
    AttendanceZone::factory()->create(['tenant_id' => $plant->tenant_id, 'work_center_id' => $plant->id, 'name' => 'Caseta de vigilancia del acceso poniente', 'latitude' => 19.4331, 'longitude' => -99.1339, 'radius_m' => 10]);
    KioskDevice::factory()->create(['tenant_id' => $plant->tenant_id, 'work_center_id' => $plant->id]);
    KioskDevice::factory()->create(['tenant_id' => $plant->tenant_id, 'work_center_id' => $plant->id, 'activated_at' => now(), 'last_seen_at' => now()]);
    $box = fn (string $section): string => "document.querySelector('section[aria-labelledby=\"{$section}\"]').getBoundingClientRect()";

    visit($url)->resize($width, 900)
        ->assertSee('Menor que la precisión')
        ->assertSee('Emitida, sin activar')
        ->assertScript(eventually("() => document.querySelectorAll('section[aria-labelledby=\"zonas\"] img.leaflet-tile').length > 0"), true)
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript('() => [...document.querySelectorAll(\'[data-slot="table-container"]\')].every((box) => box.scrollWidth <= box.clientWidth)', true)
        // The zones, the rules and the screens each take the width of the page, one under another: the short card of the rules
        // never sits beside the tall one of the screens over a hole.
        ->assertScript("() => ['zonas', 'como-marcan', 'pantallas'].every((section) => Math.abs(document.querySelector(`section[aria-labelledby=\"\${section}\"]`).getBoundingClientRect().width - document.querySelector('h1').closest('header').getBoundingClientRect().width) < 2)", true)
        ->assertScript("() => {$box('como-marcan')}.bottom < {$box('pantallas')}.top", true)
        // Wide, the steps to set a tablet sit beside its list of screens, not above it.
        ->assertScript("() => { const steps = document.querySelector('section[aria-labelledby=\"pantallas\"] ol').getBoundingClientRect(); const table = document.querySelector('section[aria-labelledby=\"pantallas\"] [data-slot=\"table-container\"]').getBoundingClientRect(); return Math.abs(steps.top - table.top) < 1 && steps.right < table.left; }", true)
        ->assertScript('() => document.querySelectorAll(\'[data-slot="sidebar-inset"] [data-slot="button"].bg-primary\').length', 1)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with(['1350 px' => 1350, '2000 px' => 2000]);

/** The company of the panel lets its centers change their rules (criterio 4.1), or not. */
function centersMayChangeRules(WorkCenter $center, bool $allowed = true): void
{
    App\Modules\Attendance\Models\AttendancePolicy::query()->updateOrCreate(['tenant_id' => $center->tenant_id], ['centers_may_override' => $allowed]);
}

it('shows RH the rules of a center, inherited, its own and locked (criterio 4.1)', function (bool $dark, bool $mobile): void {
    [$url, $plant] = centerPanel(withZone: false);
    centersMayChangeRules($plant);
    AttendanceCenterMode::factory()->create(['tenant_id' => $plant->tenant_id, 'work_center_id' => $plant->id, 'mode' => CenterMode::Company, 'out_of_zone' => 'allow_and_flag']);

    visitPage('attendance/center', $url, $dark, $mobile)
        ->assertSee('Reglas de este centro')
        ->assertSee('Propia del centro')
        ->assertSee('La empresa: bloquear la marca.')
        ->assertSee('Bloqueada')
        ->assertSee('Sin zonas, el QR se pide en toda marca');
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

it('puts each rule\'s menu under its text when the card is narrow, beside it when wide, never over its state nor with a side scroll', function (bool $mobile, int $width): void {
    [$url, $plant] = centerPanel(withZone: false);
    centersMayChangeRules($plant);
    AttendanceCenterMode::factory()->create(['tenant_id' => $plant->tenant_id, 'work_center_id' => $plant->id, 'mode' => CenterMode::Company, 'late_tolerance_minutes' => 15]);

    $page = visitPage('attendance/center', $url, mobile: $mobile)->assertSee('15 min · retardo a partir del minuto 16');
    ($mobile ? $page : resizeTo($page, $width))
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        // No state badge is under a menu: the menu sits beside the text or under it, never across it.
        ->assertScript(<<<'JS'
            () => {
                const card = document.querySelector('section[aria-labelledby="como-marcan"]');
                const badges = [...card.querySelectorAll('[data-slot="badge"]')].map((badge) => badge.getBoundingClientRect());
                const menus = [...card.querySelectorAll('[aria-labelledby^="regla-"]')].map((menu) => menu.getBoundingClientRect());
                return menus.length > 0 && badges.every((b) => menus.every((m) => b.right <= m.left || m.right <= b.left || b.bottom <= m.top || m.bottom <= b.top));
            }
            JS, true)
        // The value of a rule reads in one line, not a word or two per line.
        ->assertScript('() => { const value = [...document.querySelectorAll("p")].find((p) => p.textContent === "15 min · retardo a partir del minuto 16"); return value.getBoundingClientRect().height < parseFloat(getComputedStyle(value).lineHeight) * 1.5; }', true);
})->with([
    '375 px' => [true, 375],
    '768 px' => [false, 768],
    '1024 px' => [false, 1024],
    '1350 px' => [false, 1350],
]);

it('tells RH the company keeps the rules, and what the center keeps unapplied, while the owner does not let the centers', function (): void {
    [$url, $plant] = centerPanel();
    AttendanceCenterMode::factory()->create(['tenant_id' => $plant->tenant_id, 'work_center_id' => $plant->id, 'mode' => CenterMode::Company, 'require_qr_onsite' => false]);

    visitPage('attendance/center', $url)
        ->assertSee('Solo el dueño deja que un centro tenga reglas propias.')
        ->assertSee('Guardada sin aplicar: no pedir el QR.')
        ->assertDontSee('Propia del centro');
});

it('asks RH why before loosening a rule, and keeps it once they say', function (bool $mobile): void {
    [$url, $plant] = centerPanel();
    centersMayChangeRules($plant);

    visitPage('attendance/center', $url, mobile: $mobile)
        ->click('[aria-labelledby="regla-out_of_zone"]')
        ->click('[role="option"]:has-text("Permitir y señalar")')
        ->waitForText('¿Por qué afloja esta regla?')
        ->click('Aflojar la regla')
        ->waitForText('Escribe por qué este centro afloja la regla')
        ->fill('reason', 'El andén no tiene señal.')
        ->click('Aflojar la regla')
        ->waitForText('Reglas del centro guardadas.')
        ->assertSee('Propia del centro')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    workIn(Tenant::query()->where('slug', 'acme')->sole());
    expect(AttendanceCenterMode::query()->sole()->out_of_zone?->value)->toBe('allow_and_flag');
})->with(['desktop' => false, 'phone' => true]);

it('shows a center in the field only its tolerance and its overtime rules, that apply there (criterio 4.1)', function (bool $dark, bool $mobile): void {
    [$url, $plant] = centerPanel(withZone: false);
    centersMayChangeRules($plant);
    AttendanceCenterMode::factory()->create(['tenant_id' => $plant->tenant_id, 'work_center_id' => $plant->id, 'mode' => CenterMode::Field, 'late_tolerance_minutes' => 15]);

    visitPage('attendance/center', $url, $dark, $mobile)
        ->assertSee('Tolerancia de retardo')
        ->assertSee('15 min · retardo a partir del minuto 16')
        ->assertSee('La empresa: 10 min.')
        ->assertSee('Autorización de horas extra')
        ->assertSee('Tope interno de horas extra')
        ->assertDontSee('Fuera de zona')
        ->assertDontSee('QR en la comida');
})->with([
    'light, desktop' => [false, false],
    'dark, phone' => [true, true],
]);

it('asks RH why before raising a center\'s tolerance, and keeps it once they say', function (): void {
    [$url, $plant] = centerPanel();
    centersMayChangeRules($plant);

    visitPage('attendance/center', $url)
        ->assertSee('10 min · retardo a partir del minuto 11')
        ->click('[aria-labelledby="regla-late_tolerance_minutes"]')
        ->click('[role="option"]:has(span:text-is("20 min"))')
        ->waitForText('¿Por qué afloja esta regla?')
        ->assertSee('Tolerancia de retardo: «20 min».')
        ->fill('reason', 'Acuerdo con el sindicato.')
        ->click('Aflojar la regla')
        ->waitForText('Reglas del centro guardadas.')
        ->assertSee('20 min · retardo a partir del minuto 21')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    workIn(Tenant::query()->where('slug', 'acme')->sole());
    expect(AttendanceCenterMode::query()->sole()->late_tolerance_minutes)->toBe(20);
});

it('saves a center\'s internal cap at once when it tightens, with no reason asked', function (bool $mobile): void {
    [$url, $plant] = centerPanel();
    centersMayChangeRules($plant);

    visitPage('attendance/center', $url, mobile: $mobile)
        ->click('[aria-labelledby="regla-internal_overtime_cap_hours"]')
        ->click('[role="option"]:has(span:text-is("6 h"))')
        ->waitForText('Reglas del centro guardadas.')
        ->assertSee('6 h a la semana')
        ->assertSee('La empresa: sin tope.')
        ->assertDontSee('¿Por qué afloja esta regla?')
        ->assertNoJavaScriptErrors();

    workIn(Tenant::query()->where('slug', 'acme')->sole());
    expect(AttendanceCenterMode::query()->sole()->internal_overtime_cap_hours)->toBe(6);
})->with(['desktop' => false, 'phone' => true]);
