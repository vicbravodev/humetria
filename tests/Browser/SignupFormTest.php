<?php

declare(strict_types=1);

use App\Modules\Organization\Models\SignupLink;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\SignupLinkFactory;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

const SIGNUP_PAGE_TOKEN = 'Zy98Xw76Vu54Ts32Rq10Po98Nm76Lk54';

/** The signup link of a plant, as the person who scans its poster opens it. */
function signupPageLink(?Closure $state = null, ?string $keyword = null): string
{
    $tenant = Tenant::factory()->create(['trade_name' => 'Aceros del Norte']);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Apodaca']);
    $factory = SignupLink::factory()->withToken(SIGNUP_PAGE_TOKEN);
    $factory = $state === null ? $factory : $state($factory);
    $factory->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'keyword' => $keyword]);

    return '/alta/'.SIGNUP_PAGE_TOKEN;
}

it('opens the form of a plant with what the invitation needs and the button to send', function (bool $dark, bool $mobile): void {
    visitPage('organization-signup/form', signupPageLink(), $dark, $mobile)
        ->assertSee('Regístrese en Aceros del Norte')
        ->assertSee('Planta Apodaca')
        ->assertSee('Nombre completo')
        ->assertSee('Celular')
        ->assertSee('Correo electrónico')
        ->assertSee('Sexo')
        ->assertSee('Puesto')
        ->assertSee('Enviar solicitud');
})->with($looks);

it('asks the keyword of the poster when the link has one, without showing it', function (): void {
    visitPage('organization-signup/form', signupPageLink(keyword: 'LOBO'))
        ->assertSee('Palabra clave')
        ->assertDontSee('LOBO');
});

it('opens the privacy notice in place from its link', function (): void {
    visitPage('organization-signup/form', signupPageLink())
        ->click('aviso de privacidad')
        ->assertSee('es responsable de los datos')
        ->assertSee('derechos ARCO')
        ->assertSee('Secretaría Anticorrupción y Buen Gobierno');
});

it('says a paused link takes no requests for now', function (bool $dark, bool $mobile): void {
    visitPage('organization-signup/unavailable', signupPageLink(fn (SignupLinkFactory $link): SignupLinkFactory => $link->paused()), $dark, $mobile)
        ->assertSee('Este enlace está pausado por ahora')
        ->assertDontSee('Enviar solicitud');
})->with($looks);

it('says a closed link no longer takes requests', function (bool $dark, bool $mobile): void {
    visitPage('organization-signup/unavailable', signupPageLink(fn (SignupLinkFactory $link): SignupLinkFactory => $link->closed()), $dark, $mobile)
        ->assertSee('Este enlace ya no recibe solicitudes')
        ->assertSee('Aceros del Norte');
})->with($looks);

it('says a link that never was is not available, with no company', function (bool $dark, bool $mobile): void {
    visitPage('organization-signup/unavailable', '/alta/'.SIGNUP_PAGE_TOKEN, $dark, $mobile)
        ->assertSee('Este enlace ya no está disponible')
        ->assertSee('Pida a Recursos Humanos el enlace o el cartel vigente.');
})->with($looks);
