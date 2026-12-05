<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Models\User;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Passkeys;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * The signature of an account's passkey (laravel/passkeys, through Fortify) over a challenge we built: the manifest's hash.
 * Only a passkey of that very account verifies, with the user verified; its counter and last use move on as in a sign-in.
 */
final readonly class AccountKeys
{
    public function __construct(private GenerateVerificationOptions $generate, private VerifyPasskey $verifyPasskey) {}

    /**
     * The options for `navigator.credentials.get()` around `$challenge`, allowing only the account's passkeys.
     *
     * @param  string  $challenge  the 32 raw bytes of the manifest's SHA-256
     * @return array<mixed>
     */
    public function options(User $user, string $challenge): array
    {
        return WebAuthn::toBrowserArray(PublicKeyCredentialRequestOptions::create(
            challenge: $challenge,
            rpId: Passkeys::relyingPartyId(),
            allowCredentials: $this->generate->allowCredentials($user),
            userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            timeout: Passkeys::timeout(),
        ));
    }

    /**
     * The passkey of `$user` that answered `$options`, as stored after the answer, or null for any answer that does not
     * verify (one answer for every cause).
     *
     * @param  array<mixed>  $options  as `options` gave them
     * @param  array<mixed>  $response  the browser's PublicKeyCredential as JSON
     */
    public function verify(User $user, array $options, array $response): ?CredentialRecord
    {
        try {
            $passkey = ($this->verifyPasskey)(
                WebAuthn::fromJson(json_encode($response, JSON_THROW_ON_ERROR), PublicKeyCredential::class),
                WebAuthn::fromJson(json_encode($options, JSON_THROW_ON_ERROR), PublicKeyCredentialRequestOptions::class),
                $user,
            );

            return WebAuthn::fromJson(json_encode($passkey->credential, JSON_THROW_ON_ERROR), CredentialRecord::class);
        } catch (Throwable) {
            return null;
        }
    }
}
