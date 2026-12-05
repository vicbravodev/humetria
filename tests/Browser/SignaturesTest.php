<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Signatures\Contracts\SignableSource;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Support\WebAuthn;
use Tests\Support\FakeSignableSource;
use Tests\Support\SoftAuthenticator;
use Webauthn\PublicKeyCredential;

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
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);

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
