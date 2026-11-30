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
        ->assertSee('Lo invitamos a la evaluación NOM-035')
        ->assertSee('Empieza por el ícono de la app.')
        ->assertSee('Ícono de Humetría')
        ->assertSee('Si lo dejas vacío usamos «Grupo Altama»')
        ->assertSee('0 de 12')
        ->assertSee('En los teléfonos que ya instalaron la app')
        ->assertSee('Arriba iPhone, abajo Android.');
})->with($looks);

it('shows the owner the icon its app has, and counts the short name as it is typed', function (bool $dark, bool $mobile): void {
    Illuminate\Support\Facades\Storage::fake('public');
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar']);
    $image = imagecreatetruecolor(512, 512);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 31, 58, 138));
    $path = tempnam(sys_get_temp_dir(), 'icon').'.png';
    imagepng($image, $path);
    resolve(App\Modules\Tenancy\Actions\SetTenantAppIcon::class)->handle($tenant, $path, '#ffffff');
    test()->actingAs(ownerOf($tenant));

    visitPage('tenancy/brand', '/admin/acme/brand', $dark, $mobile)
        ->assertSee('Subido')
        ->assertDontSee('Empieza por el ícono de la app.')
        ->fill('#short-name', 'Altamar')
        ->assertSee('7 de 12');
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

    visit('/admin/acme')
        ->click('[data-sidebar="group-label"] >> text=Empresa')
        ->click('Configuración')
        ->click('Marca')
        ->assertPathIs('/admin/acme/brand');

    test()->actingAs(memberOf($tenant, TenantRole::Hr));

    visit('/admin/acme')->assertDontSee('Marca');
});

it('tells the owner the address for replies waits for its link, and offers it again', function (bool $dark, bool $mobile): void {
    Illuminate\Support\Facades\Notification::fake();
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar', 'reply_to' => 'rh@grupoaltamar.mx']);
    test()->actingAs(ownerOf($tenant));

    visitPage('tenancy/brand', '/admin/acme/brand', $dark, $mobile)
        ->assertSee('Nombre del remitente')
        ->assertSee('Pendiente de confirmar')
        ->assertSee('Mientras nadie lo abra, las respuestas siguen llegando a Humetría.')
        ->assertSee('Responder a: Humetría, hasta que confirmes rh@grupoaltamar.mx')
        ->click('Reenviar enlace')
        ->assertSee('Te mandamos el enlace otra vez.');
})->with($looks);

it('lets whoever reads the address confirm it, without an account', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar', 'reply_to' => 'rh@grupoaltamar.mx']);
    $link = Illuminate\Support\Facades\URL::temporarySignedRoute('reply-to.show', now()->addDay(), [
        'tenant' => $tenant->id,
        'for' => App\Modules\Tenancy\Actions\SendReplyToConfirmation::fingerprint('rh@grupoaltamar.mx'),
    ]);

    visitPage('tenancy/reply-to-confirm', $link, $dark, $mobile)
        ->assertSee('Confirma el correo de respuesta')
        ->assertSee('Grupo Altamar quiere que las respuestas de su gente')
        ->click('Confirmar dirección')
        ->assertSee('Dirección confirmada');

    expect($tenant->refresh()->reply_to_confirmed_at)->not->toBeNull();
})->with($looks);

it('shows the owner a company with its whole brand: both logos, its accent, its icon and its address confirmed', function (bool $dark, bool $mobile): void {
    Illuminate\Support\Facades\Storage::fake('public');
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar', 'brand_color' => '#1f3a8a', 'reply_to' => 'rh@grupoaltamar.mx', 'reply_to_confirmed_at' => now(), 'app_short_name' => 'Altamar']);
    $image = function (int $width, int $height): string {
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 31, 58, 138));
        $path = tempnam(sys_get_temp_dir(), 'brand').'.png';
        imagepng($canvas, $path);

        return $path;
    };
    resolve(App\Modules\Tenancy\Actions\SetTenantLogo::class)->handle($tenant, $image(300, 120));
    resolve(App\Modules\Tenancy\Actions\SetTenantLogo::class)->handle($tenant, $image(300, 120), dark: true);
    resolve(App\Modules\Tenancy\Actions\SetTenantAppIcon::class)->handle($tenant, $image(512, 512), '#ffffff');
    test()->actingAs(ownerOf($tenant));

    visitPage('tenancy/brand', '/admin/acme/brand', $dark, $mobile)
        ->assertSee('Claro y oscuro')
        ->assertSee('Color propio')
        ->assertSee('Subido')
        ->assertSee('Confirmado')
        ->assertSee('Responder a: rh@grupoaltamar.mx')
        ->assertPresent('[aria-label="Quitar: Logo para modo claro"]')
        ->assertPresent('[aria-label="Quitar: Logo para modo oscuro"]')
        ->assertPresent('[aria-label="Quitar: Ícono de la app"]');
})->with($looks);

/** Whether the content of the panel fits its column: nothing cut at its right edge (the panel clips what overflows). */
const FITS_THE_PANEL = '() => { const main = document.querySelector("main"); return main.scrollWidth <= main.clientWidth; }';

/** A company with its whole brand, as the owner of «Grupo Altamar» at /admin/acme sets it. */
function wholeBrand(): Tenant
{
    Illuminate\Support\Facades\Storage::fake('public');
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar', 'brand_color' => '#1f3a8a', 'app_short_name' => 'Altamar']);
    $image = function (int $width, int $height): string {
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 31, 58, 138));
        $path = tempnam(sys_get_temp_dir(), 'brand').'.png';
        imagepng($canvas, $path);

        return $path;
    };
    resolve(App\Modules\Tenancy\Actions\SetTenantLogo::class)->handle($tenant, $image(480, 120));
    resolve(App\Modules\Tenancy\Actions\SetTenantLogo::class)->handle($tenant, $image(480, 120), dark: true);
    resolve(App\Modules\Tenancy\Actions\SetTenantAppIcon::class)->handle($tenant, $image(512, 512), '#ffffff');
    test()->actingAs(ownerOf($tenant));

    return $tenant;
}

it('keeps «Marca» whole on a tablet with the panel\'s menu open: Configuración puts its sections above until both fit', function (bool $dark): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar']);
    test()->actingAs(ownerOf($tenant));

    visitPage('tenancy/brand', '/admin/acme/brand', $dark)
        ->resize(768, 1024)
        ->assertScript(FITS_THE_PANEL, true);
})->with([[false], [true]]);

it('fits the whole brand on the narrowest phone: a wide logo in its row and each mode of the accent above its pair', function (bool $dark): void {
    wholeBrand();

    visitPage('tenancy/brand', '/admin/acme/brand', $dark, true)
        ->resize(320, 700)
        ->assertScript(FITS_THE_PANEL, true);
})->with([[false], [true]]);

it('draws the seal of each miniature in its own mode, whatever the mode of the page', function (bool $dark): void {
    wholeBrand();

    visitPage('tenancy/brand', '/admin/acme/brand', $dark)
        ->assertScript('() => [...document.querySelectorAll("[aria-label=\"Vista previa\"] img[src*=\"humetria-sello\"]")].filter((image) => image.checkVisibility()).map((image) => image.src.split("/").pop())', [
            'humetria-sello-hecho-con-gris.svg',
            'humetria-sello-hecho-con-blanco.svg',
            'humetria-sello-hecho-con-gris.svg',
        ]);
})->with([[false], [true]]);

it('keeps «Mi portal» and «Marcar entrada» on one line in the miniatures beside the cards', function (int $width): void {
    wholeBrand();

    visitPage('tenancy/brand', '/admin/acme/brand')
        ->resize($width, 900)
        ->assertScript('() => [...document.querySelectorAll("[aria-label=\"Vista previa\"] span")].filter((span) => ["Mi portal", "Marcar entrada"].includes(span.textContent)).map((span) => { const range = document.createRange(); range.selectNodeContents(span); return range.getClientRects().length; })', [1, 1, 1, 1]);
})->with([1440, 2000]);
