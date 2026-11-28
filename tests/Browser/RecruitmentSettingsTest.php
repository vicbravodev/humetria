<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Tenant;

require_once __DIR__.'/form-sheet-helpers.php';

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/** The company opens Reclutamiento for the first time; returns the address of its settings. */
function recruitmentSettingsBrowserSetup(): string
{
    $url = signInToPanel();
    workIn(Tenant::query()->where('slug', 'acme')->firstOrFail());

    return "{$url}/recruitment/settings";
}

it('shows the settings every vacancy follows', function (bool $dark, bool $mobile): void {
    visitPage('recruitment/settings', recruitmentSettingsBrowserSetup(), $dark, $mobile)
        ->assertSee('Ajustes de reclutamiento')
        ->assertSee('Aviso de privacidad para candidatos')
        ->assertSee('Versión 1')
        ->assertSee('6 meses')
        ->assertSee('2 años')
        ->assertSee('24 horas después')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('shows the catalogs, the emails and the stages of the pipeline', function (): void {
    $url = recruitmentSettingsBrowserSetup();

    visitPage('recruitment/settings', "{$url}?tab=catalogs")->assertSee('Motivos de rechazo')->assertSee('OCC Mundial')->assertNoJavaScriptErrors();
    visitPage('recruitment/settings', "{$url}?tab=emails")->assertSee('Postulación recibida')->assertNoJavaScriptErrors();
    visitPage('recruitment/settings', "{$url}?tab=process")->assertValue('#stage-6-name', 'Contratado')->assertNoJavaScriptErrors();
});

it('reads the fixed statement in place', function (): void {
    visitPage('recruitment/settings', recruitmentSettingsBrowserSetup())
        ->press('Ver texto')
        ->assertSee('Nunca pedimos certificado de no embarazo ni prueba de VIH')
        ->assertNoJavaScriptErrors();
});

it('edits the privacy notice in the side panel, the whole width of a phone', function (bool $mobile): void {
    $url = recruitmentSettingsBrowserSetup();

    assertFormSheet(($mobile ? visit($url)->on()->mobile() : visit($url))->press('Editar aviso'), $mobile);
})->with(['desktop' => false, 'mobile' => true]);

it('adds a source from its dialog', function (): void {
    visitPage('recruitment/settings', recruitmentSettingsBrowserSetup().'?tab=catalogs')
        ->press('Nueva fuente')
        ->fill('#sources-name', 'Feria de empleo')
        ->press('Guardar')
        ->assertSee('Feria de empleo')
        ->assertNoJavaScriptErrors();
});

it('says which new stage lacks its name', function (): void {
    visitPage('recruitment/settings', recruitmentSettingsBrowserSetup().'?tab=process')
        ->press('Agregar etapa')
        ->press('Guardar proceso')
        ->assertSee('Escribe el nombre de la etapa.')
        ->assertNoJavaScriptErrors();
});

it('says why the sources of the platform cannot be renamed nor archived', function (): void {
    visitPage('recruitment/settings', recruitmentSettingsBrowserSetup().'?tab=catalogs')
        ->assertSee('Humetría la usa para registrar de dónde llega cada postulación')
        ->assertMissing('[aria-label="Acciones de Página de empleos"]')
        ->assertMissing('[aria-label="Acciones de Candidato interno"]')
        ->assertPresent('[aria-label="Acciones de OCC Mundial"]')
        ->assertNoJavaScriptErrors();
});
