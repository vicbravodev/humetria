<?php

declare(strict_types=1);

use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Tenancy\Models\Tenant;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/** A candidate asked for their data 16 days ago: 4 days left. */
function askedForDataInBrowser(): void
{
    signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $candidate = Candidate::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Itzel Garza Ochoa', 'email' => 'i.garza@correo.mx']);
    DataRequest::factory()->create(['tenant_id' => $tenant->id, 'candidate_id' => $candidate->id, 'received_at' => now()->subDays(16), 'due_on' => now(config()->string('app.display_timezone'))->addDays(4)->toDateString()]);
}

it('shows the ARCO requests with their written clock and the request due first', function (bool $dark, bool $mobile): void {
    askedForDataInBrowser();

    visitPage('recruitment/privacy', '/admin/acme/recruitment/privacy', $dark, $mobile)
        ->assertSee('Privacidad de candidatos')
        ->assertSee('1 solicitud abierta')
        ->assertSee('La solicitud de acceso a sus datos de Itzel Garza Ochoa vence en 4 días.')
        ->assertSee('Faltan 4 días')
        ->assertSee('Exportar datos de un candidato')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('answers a request from its notice', function (): void {
    askedForDataInBrowser();

    visitPage('recruitment/privacy', '/admin/acme/recruitment/privacy', false, false)
        ->click('Atender ahora')
        ->assertSee('¿Registrar la respuesta?')
        ->click('Registrar respuesta')
        ->assertSee('Registramos la respuesta y le escribimos a la persona.')
        ->assertNoJavaScriptErrors();

    expect(DataRequest::query()->withoutGlobalScopes()->sole()->status)->toBe('answered');
});

it('the candidate downloads their data from the link of the answer, once', function (bool $dark, bool $mobile): void {
    askedForDataInBrowser();
    $request = DataRequest::query()->withoutGlobalScopes()->sole();
    $request->update(['status' => 'answered', 'answered_at' => now()]);
    $url = resolve(App\Modules\Recruitment\Support\DataDownloadLinks::class)->issue($request);

    visitPage('recruitment/public/data-download', (string) parse_url($url, PHP_URL_PATH), $dark, $mobile)
        ->assertSee('Su copia está lista')
        ->assertSee('Descargar mis datos')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('a download link that no longer works says so', function (): void {
    askedForDataInBrowser();

    visitPage('recruitment/public/data-download', '/empleos/acme/mis-datos/'.str_repeat('0f', 32))
        ->assertSee('Este enlace ya no funciona');
});

it('the notice of an answer that has not reached the person follows it up, never answers it again', function (): void {
    askedForDataInBrowser();
    DataRequest::query()->withoutGlobalScopes()->update(['status' => 'answered', 'answered_at' => now(), 'delivery_failed_at' => now()]);

    visitPage('recruitment/privacy', '/admin/acme/recruitment/privacy', false, false)
        ->assertSee('vence en 4 días')
        ->assertSee('Reenviar respuesta')
        ->assertSee('Registrar entrega por otro medio')
        ->assertDontSee('Atender ahora')
        ->click('Registrar entrega por otro medio')
        ->assertSee('Cómo se la entregaste')
        ->assertDontSee('¿Registrar la respuesta?')
        ->assertNoJavaScriptErrors();
});

it('corrects the data of a rectification and cancels the data of an erasure from the menu of each request', function (): void {
    askedForDataInBrowser();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    $rogelio = Candidate::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Rogelio Cantú Villareal', 'email' => 'rogelio@example.com', 'mobile' => '+528112345678']);
    DataRequest::factory()->create(['tenant_id' => $tenant->id, 'candidate_id' => $rogelio->id, 'type' => 'rectification', 'status' => 'open', 'details' => 'Mi segundo apellido es Villarreal.']);
    $mariana = Candidate::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Mariana López Ríos', 'email' => 'mariana@example.com']);
    DataRequest::factory()->create(['tenant_id' => $tenant->id, 'candidate_id' => $mariana->id, 'type' => 'cancellation', 'status' => 'open']);

    $page = visitPage('recruitment/privacy', '/admin/acme/recruitment/privacy', false, false)
        ->assertSee('«Mi segundo apellido es Villarreal.»');
    $page->click('[aria-label="Acciones de la solicitud de rogelio@example.com"]')->click('Corregir datos')
        ->assertSee('Corregir datos de Rogelio Cantú Villareal')
        ->fill('#rectify-name', 'Rogelio Cantú Villarreal')
        ->click('[role="dialog"] button:has-text("Guardar y responder")')
        ->assertSee('Corregimos sus datos y le escribimos a la persona.');
    $page->click('[aria-label="Acciones de la solicitud de mariana@example.com"]')->click('Cancelar sus datos')
        ->assertSee('¿Cancelar los datos de Mariana López Ríos?')
        ->click('[role="dialog"] button:has-text("Cancelar sus datos")')
        ->assertSee('Cancelamos sus datos y le escribimos a la persona.')
        ->assertNoJavaScriptErrors();

    expect($rogelio->refresh()->name)->toBe('Rogelio Cantú Villarreal')->and($mariana->refresh()->blocked_at)->not->toBeNull();
});
