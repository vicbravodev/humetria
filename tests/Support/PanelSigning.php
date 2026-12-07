<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\PublicKeyCredential;

/**
 * An account signs a document in the panel, as the page does: a passkey registered as Fortify registers it, then the stroke,
 * then the key's answer. For the tests of the modules whose documents an account signs (the Comisión, whoever declares).
 */
final class PanelSigning
{
    public const array STROKE = ['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10], [20, 5]]]];

    /** A passkey of `$user`; gives the device that holds it. Needs `fortify.passkeys` on localhost. */
    public static function passkey(User $user): SoftAuthenticator
    {
        config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
        $device = new SoftAuthenticator;
        $options = (new GenerateRegistrationOptions)($user);
        $answer = $device->create(WebAuthn::toBrowserArray($options));
        (new StorePasskey)($user, 'Llave', WebAuthn::fromJson(json_encode($answer, JSON_THROW_ON_ERROR), PublicKeyCredential::class), $options);

        return $device;
    }

    /**
     * The addresses of signing `$reference` of `$kind` in the panel of `$tenant`.
     *
     * @return array{show: string, options: string, store: string}
     */
    public static function urls(string $tenant, string $kind, string $reference): array
    {
        $at = ['tenant' => $tenant, 'kind' => $kind, 'reference' => $reference];

        return ['show' => route('tenant.signatures.show', $at), 'options' => route('tenant.signatures.options', $at), 'store' => route('tenant.signatures.store', $at)];
    }

    /** Begins the signature of `$user` (with a stroke) and gives what `options` answered. */
    public static function begin(User $user, string $tenant, string $kind, string $reference): TestResponse
    {
        return test()->actingAs($user)->postJson(self::urls($tenant, $kind, $reference)['options'], ['stroke' => self::STROKE]);
    }

    /** `$user` signs with the key `$device` holds (a new passkey when none): begin, then the key's answer. */
    public static function sign(User $user, string $tenant, string $kind, string $reference, ?SoftAuthenticator $device = null): TestResponse
    {
        $device ??= self::passkey($user);
        $begun = self::begin($user, $tenant, $kind, $reference)->assertOk()->json();

        return self::complete($user, $tenant, $kind, $reference, $device, $begun);
    }

    /**
     * Completes a signature begun (`$begun`, what `options` answered) with the key `$device` holds.
     *
     * @param  array<mixed>  $begun
     */
    public static function complete(User $user, string $tenant, string $kind, string $reference, SoftAuthenticator $device, array $begun): TestResponse
    {
        $options = is_array($begun['options'] ?? null) ? $begun['options'] : [];

        return test()->actingAs($user)->postJson(self::urls($tenant, $kind, $reference)['store'], ['pending' => $begun['pending'] ?? null, 'credential' => $device->get($options, $user->getPasskeyUserHandle())]);
    }
}
