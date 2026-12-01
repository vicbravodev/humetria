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

it('shows the sign-in of a company with its name, accent and seal, and lands in it', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar', 'brand_color' => '#1f3a8a']);
    $member = memberOf($tenant, TenantRole::Hr);

    visitPage('sso/company-login', '/admin/acme/login', $dark, $mobile)
        ->assertSee('Entra a Grupo Altamar')
        ->assertSee('Con tu cuenta del panel de Recursos Humanos.')
        ->assertSee('Entrar con llave de acceso')
        ->assertDontSee('Continuar con SSO')
        ->assertSee('¿No trabajas en Grupo Altamar?')
        ->assertScript('() => getComputedStyle(document.documentElement).getPropertyValue("--primary").trim() !== "#0b7a6f"', true)
        ->assertScript('() => document.querySelectorAll("a[href*=\"utm_content=login\"]").length', 1)
        ->assertScript('() => document.querySelectorAll("img[src*=\"humetria-horizontal\"]").length', 0)
        ->fill('#email', $member->email)
        ->fill('#password', 'password')
        ->click('Iniciar sesión')
        ->assertPathIs('/admin/acme');
})->with($looks);

it('offers the single sign-on of a company that has it', function (bool $dark, bool $mobile): void {
    ssoReady('acme');

    visitPage('sso/company-login', '/admin/acme/login', $dark, $mobile)
        ->assertSee('Continuar con SSO');
})->with($looks);

it('keeps the company\'s name on the 2FA challenge of a sign-in started there', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar', 'brand_color' => '#1f3a8a']);
    $member = memberOf($tenant, TenantRole::Hr);
    $member->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

    visitPage('sso/company-login', '/admin/acme/login', $dark, $mobile)
        ->fill('#email', $member->email)
        ->fill('#password', 'password')
        ->click('Iniciar sesión')
        ->assertPathIs('/admin/two-factor-challenge')
        ->assertSee('Entra a Grupo Altamar')
        ->assertSee('Código de verificación')
        ->assertScript('() => document.querySelectorAll("a[href*=\"utm_content=login\"]").length', 1)
        ->assertScript('() => document.querySelectorAll("img[src*=\"humetria-horizontal\"]").length', 0);
})->with($looks);

it('brings a refused single sign-on back to the company\'s sign-in, with what went wrong', function (): void {
    ssoReady('acme');
    idpAnswers(discovery: ['issuer' => 'https://otro.test']);

    visitPage('sso/company-login', '/admin/acme/login')
        ->click('Continuar con SSO')
        ->assertPathIs('/admin/acme/login')
        ->assertSee('No pudimos iniciar tu sesión con SSO.');
});

it('draws the company\'s app icon large and faint in the corner of the side of its sign-in, as well as on its tile, only where it clears the words', function (bool $dark): void {
    Illuminate\Support\Facades\Storage::fake('public');
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Grupo Altamar', 'brand_color' => '#1f3a8a']);
    $icon = imagecreatetruecolor(512, 512);
    imagefill($icon, 0, 0, (int) imagecolorallocate($icon, 31, 58, 138));
    $path = tempnam(sys_get_temp_dir(), 'icon').'.png';
    imagepng($icon, $path);
    resolve(App\Modules\Tenancy\Actions\SetTenantAppIcon::class)->handle($tenant, $path, '#ffffff');

    $shown = '() => [...document.querySelectorAll("aside[aria-hidden] img")].filter((image) => image.checkVisibility()).length';

    visitPage('sso/company-login', '/admin/acme/login', $dark)
        ->resize(1350, 768)
        ->assertScript($shown, 2)
        ->assertScript('() => document.querySelector("aside[aria-hidden] img").getBoundingClientRect().top > document.querySelector("aside[aria-hidden] p").getBoundingClientRect().bottom', true)
        // Narrower, the side is too short for it to clear «El panel de Recursos Humanos de…»: only the tile.
        ->resize(1024, 800)
        ->assertScript($shown, 1);
})->with([[false], [true]]);
