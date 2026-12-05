<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Organization\Models\Employee;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\WorkerKeys;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Support\WebAuthn;
use Tests\Support\FakeSignableSource;
use Tests\Support\SoftAuthenticator;
use Webauthn\PublicKeyCredential;

/**
 * A script that tells whether the signature pad keeps the 5:2 of the acta's box (so the stroke is never squashed), at least
 * 120 px tall to sign with a finger and at most 600 px wide on a large screen.
 */
function padIsFiveByTwo(): string
{
    return "() => { const pad = document.querySelector('canvas[aria-label=\"Recuadro para trazar la firma\"]').getBoundingClientRect(); return Math.abs(pad.width / pad.height - 2.5) < 0.05 && pad.height >= 120 && pad.width <= 600; }";
}

/** The fake module's document, and Ana of Autopartes Demo, who enters her pages with a link; with a key linked when `$withKey`. */
function signingInPortal(bool $withKey = true): array
{
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $source = new FakeSignableSource;
    app()->instance(FakeSignableSource::class, $source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);

    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Autopartes Demo']);
    workIn($tenant);
    $ana = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Solís']);

    if ($withKey) {
        $keys = resolve(WorkerKeys::class);
        $key = $keys->verifyRegistration($ana->id, (new SoftAuthenticator)->create($keys->registrationOptions($ana->id, 'Ana')));
        WorkerCredential::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'credential_id' => $key?->credentialId, 'public_key' => $key?->publicKey]);
    }

    return ['source' => $source, 'ana' => $ana, 'url' => '/me/acme/sign?kind='.FakeSignableSource::KIND.'&reference=policy-1', 'enter' => enteringTo($ana->id, 'Firmar documento')];
}

it('shows the person the document and the pad to sign it with their key', function (bool $dark, bool $mobile, string $shot): void {
    $portal = signingInPortal();

    $page = visitPage('signatures/portal-sign', $portal['url'], $dark, $mobile, $portal['enter'])
        ->assertSee('Autopartes Demo')
        ->assertSee('Recibí la política de prevención')
        ->assertSee('Trace su firma')
        ->assertSee('Confirmar con su llave')
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript(padIsFiveByTwo(), true);

    $page->screenshot(fullPage: true, filename: $shot);
})->with([
    'light' => [false, false, 'signatures-portal-sign-light'],
    'dark' => [true, false, 'signatures-portal-sign-dark'],
    'phone' => [false, true, 'signatures-portal-sign-375'],
]);

it('lets the person sign with the key alone when they cannot draw, and draw again', function (): void {
    $portal = signingInPortal();

    visitPage('signatures/portal-sign', $portal['url'], mobile: true, reach: $portal['enter'])
        ->press('No puedo trazar')
        ->assertSee('Firmará solo con su llave. El acta lo dirá y mostrará su nombre.')
        ->assertSee('Confirme con su llave')
        ->assertButtonEnabled('Confirmar con su llave')
        ->screenshot(fullPage: true, filename: 'signatures-portal-sign-cannot-trace')
        ->press('Volver a trazar')
        ->assertSee('Trace su firma')
        ->assertButtonDisabled('Confirmar con su llave');
});

it('shows a signed document as «Firmado», with its acta and the way back', function (bool $dark): void {
    $portal = signingInPortal();
    // Signed and no longer asked of her: the page shows her acta.
    $portal['source']->askedOf = 'nobody';
    $acta = Signature::factory()->create(['tenant_id' => $portal['ana']->tenant_id, 'signer_employee_id' => $portal['ana']->id, 'signer_name' => 'Ana Solís', 'kind' => FakeSignableSource::KIND, 'reference' => 'policy-1']);

    $page = visitPage('signatures/portal-sign', $portal['url'], $dark, true, enteringTo($portal['ana']->id, 'Firmado'))
        ->assertSee('Firmado')
        ->assertSee('Su firma quedó registrada en su acta.')
        ->assertSee(App\Modules\Signatures\Support\SignatureFolio::of($acta))
        ->assertSee('Ver mi acta');

    $page->screenshot(fullPage: true, filename: 'signatures-portal-signed-'.($dark ? 'dark' : 'light'));
})->with(['light' => false, 'dark' => true]);

it('sends a person without a key to create one, and offers reading without a signature where the module allows it', function (): void {
    $portal = signingInPortal(withKey: false);
    $portal['source']->unsignedUrl = '/me/acme';

    visitPage('signatures/portal-sign', $portal['url'], mobile: true, reach: $portal['enter'])
        ->assertSee('Para firmar necesita su llave')
        ->assertSee('Crear mi llave')
        ->assertSee('Confirmación sin firma')
        ->assertDontSee('Confirmar con su llave')
        ->screenshot(fullPage: true, filename: 'signatures-portal-sign-no-key');
});

/** The panel of a company whose policy asks the account to sign it; with a passkey of the account when `$withKey`. */
function signingInPanel(bool $withKey): string
{
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    app()->instance(FakeSignableSource::class, new FakeSignableSource);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);

    $user = User::factory()->create();

    if ($withKey) {
        $options = (new GenerateRegistrationOptions)($user);
        $answer = (new SoftAuthenticator)->create(WebAuthn::toBrowserArray($options));
        (new StorePasskey)($user, 'Llave', WebAuthn::fromJson(json_encode($answer, JSON_THROW_ON_ERROR), PublicKeyCredential::class), $options);
    }

    return signInToPanel($user).'/sign/'.FakeSignableSource::KIND.'/risk-1';
}

it('shows the document and the pad to sign it with the account key', function (bool $dark, bool $mobile, string $shot): void {
    $page = visitPage('signatures/panel-sign', signingInPanel(withKey: true), dark: $dark, mobile: $mobile)
        ->assertSee('Firmar documento')
        ->assertSee('Recibí la política de prevención')
        ->assertSee('Confirmar con mi llave')
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript(padIsFiveByTwo(), true);

    $page->screenshot(fullPage: true, filename: $shot);
})->with([
    'light' => [false, false, 'signatures-panel-sign-light'],
    'dark' => [true, false, 'signatures-panel-sign-dark'],
    'phone' => [false, true, 'signatures-panel-sign-375'],
]);

it('sends an account without a passkey to create one in Seguridad', function (): void {
    visitPage('signatures/panel-sign', signingInPanel(withKey: false))
        ->assertSee('Ir a Seguridad')
        ->assertDontSee('Confirmar con mi llave')
        ->screenshot(fullPage: true, filename: 'signatures-panel-sign-no-key');
});
