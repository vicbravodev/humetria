<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\NoticeMutes;

// «Mis avisos» (artboard MisAvisos): light and dark, on a desktop and on a phone; without a mobile; and the person who turns a
// topic off from their «Cuenta».

/** Ana, of Aceros del Norte, with her mobile or without it. Returns her id. */
function noticesPersonForBrowser(?string $mobile = '+528112344321'): string
{
    $tenant = Tenant::query()->where('slug', 'acme')->first() ?? Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    workIn($tenant);

    return Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Sol', 'email' => 'ana@acme.mx', 'mobile' => $mobile])->id;
}

/** Into the person's start, proved with a code, and on to «Mis avisos», which shows `$text`. */
function intoMyNotices(string $person, string $text): Closure
{
    $enter = enteringProvedTo($person, 'Cuenta');

    return fn ($pending) => openPath($enter($pending), '/me/acme/notices')->waitForText($text);
}

it('shows the topics the person may turn off and the ones that always arrive', function (bool $dark, bool $mobile): void {
    $person = noticesPersonForBrowser();

    visitPage('worker-access/notices', '/me/acme', $dark, $mobile, intoMyNotices($person, 'Puede apagarlos'))
        ->assertSee('al celular que termina en 4321')
        ->assertSee('El correo siempre llega')
        ->assertPresent('[role="switch"][aria-label="Recibir por WhatsApp: Vacaciones"][aria-checked="true"]')
        ->assertSee('Le llegan siempre')
        ->assertSee('Su empresa se los manda siempre.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with([
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
]);

it('tells a person without a mobile that their notices come by mail, with no switch', function (): void {
    $person = noticesPersonForBrowser(null);

    visitPage('worker-access/notices', '/me/acme', false, true, intoMyNotices($person, 'No tiene un celular registrado'))
        ->assertSee('Sus avisos le llegan por correo.')
        ->assertSee('Pida a RH que lo registre.')
        ->assertDontSee('El correo siempre llega')
        ->assertDontSee('elige')
        ->assertMissing('[role="switch"]')
        ->assertDontSee('Guardar mis avisos');
});

it('turns a topic off from «Cuenta» and keeps it off', function (): void {
    $person = noticesPersonForBrowser();

    $page = visitPage('worker-access/home', '/me/acme', false, true, enteringProvedTo($person, 'Cuenta'))
        ->press('Cuenta')
        ->click('Mis avisos')
        ->waitForText('Puede apagarlos')
        ->click('[aria-label="Recibir por WhatsApp: Vacaciones"]')
        ->assertPresent('[aria-label="Recibir por WhatsApp: Vacaciones"][aria-checked="false"]')
        ->press('Guardar mis avisos')
        ->waitForText('Guardamos sus avisos.')
        ->assertPresent('[aria-label="Recibir por WhatsApp: Vacaciones"][aria-checked="false"]');
    pageIsHealthy($page, true);

    expect(resolve(NoticeMutes::class)->mutedTopics($person))->toBe([NoticeTopic::Leave]);
});
