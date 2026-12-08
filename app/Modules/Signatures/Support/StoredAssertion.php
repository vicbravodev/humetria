<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Modules\WorkerAccess\Contracts\DeviceKeys;
use Illuminate\Contracts\Encryption\DecryptException;
use RuntimeException;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Uid\Uuid;
use Throwable;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\TrustPath\EmptyTrustPath;

/**
 * Whether a stored acta still proves itself, from its own columns alone: its manifest, rebuilt from them, is the hash it
 * stored, and its text (when it can be decrypted) is the one hashed; with a key, the answer it kept verifies against the copy
 * of the public key it kept, with the hash as challenge, at the relying party and origin it kept. The key's row, its revocation,
 * its counter and today's domain settings are never asked, so the acta verifies after the key is revoked or deleted or the
 * domain changes. An acta of the app's phone verifies the same way, with the phone's key over `sign:` and the hash. A badge
 * acta proves its hash only.
 */
final class StoredAssertion
{
    public static function holds(Signature $signature): bool
    {
        $manifest = Manifest::ofSignature($signature);

        if (! hash_equals($signature->manifest_sha256, $manifest) || ! self::textHolds($signature)) {
            return false;
        }

        return match ($signature->method) {
            SignatureMethod::Badge => true,
            SignatureMethod::AppKey => self::phoneSigned($signature, hex2bin($manifest) ?: ''),
            default => self::keySigned($signature, hex2bin($manifest) ?: ''),
        };
    }

    /** Whether the frozen text can still be decrypted: when its key is lost, only the hashes speak for it. */
    public static function textReadable(Signature $signature): bool
    {
        try {
            $signature->getAttribute('text');
        } catch (DecryptException) {
            return false;
        }

        return true;
    }

    /** The text is the one hashed; one that can no longer be decrypted (its key lost) leaves the hashes to decide. */
    private static function textHolds(Signature $signature): bool
    {
        try {
            $text = $signature->getAttribute('text');
        } catch (DecryptException) {
            return true;
        }

        return is_string($text) && hash_equals($signature->text_sha256, Manifest::textSha256($text));
    }

    /** The phone's key, as the acta kept it, signed `sign:` and the hash; a person's acta only with a key of theirs. */
    private static function phoneSigned(Signature $signature, string $challenge): bool
    {
        $signed = $signature->assertion['signature'] ?? null;

        return $signature->signer_employee_id !== null && hash_equals($signature->signer_employee_id, $signature->key_user_handle ?? '')
            && is_string($signed) && resolve(DeviceKeys::class)->verifies($signature->key_public_key ?? '', Signing::APP_PURPOSE.":{$challenge}", $signed);
    }

    private static function keySigned(Signature $signature, string $challenge): bool
    {
        // A person's key carries their id as its user handle: a key of anyone else does not sign their acta.
        if ($signature->signer_employee_id !== null && ! hash_equals($signature->signer_employee_id, $signature->key_user_handle ?? '')) {
            return false;
        }

        try {
            $credential = self::serializer()->denormalize($signature->assertion, PublicKeyCredential::class, 'json');
            $assertion = $credential->response;

            if (! $assertion instanceof AuthenticatorAssertionResponse) {
                return false;
            }

            $steps = new CeremonyStepManagerFactory;
            $steps->setAllowedOrigins([$signature->key_origin ?? '']);
            $steps->setCounterChecker(new IgnoreCounter);
            $rpId = $signature->key_rp_id ?? '';

            AuthenticatorAssertionResponseValidator::create($steps->requestCeremony())->check(
                self::record($signature),
                $assertion,
                PublicKeyCredentialRequestOptions::create(challenge: $challenge, rpId: $rpId, userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED),
                $rpId,
                null,
            );

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** The key as the acta kept it: its id, public key and user handle; neither its counter nor its backup state. */
    private static function record(Signature $signature): CredentialRecord
    {
        return CredentialRecord::create(
            publicKeyCredentialId: self::decode($signature->key_credential_id ?? ''),
            type: PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
            transports: [],
            attestationType: 'none',
            trustPath: EmptyTrustPath::create(),
            aaguid: Uuid::fromString('00000000-0000-0000-0000-000000000000'),
            credentialPublicKey: self::decode($signature->key_public_key ?? ''),
            // A person's handle is their id as written; an account's (an HMAC, binary) is kept in base64url.
            userHandle: $signature->signer_user_id === null ? $signature->key_user_handle ?? '' : self::decode($signature->key_user_handle ?? ''),
            counter: 0,
            backupEligible: null,
        );
    }

    private static function serializer(): Serializer
    {
        $serializer = (new WebauthnSerializerFactory(AttestationStatementSupportManager::create([NoneAttestationStatementSupport::create()])))->create();

        return $serializer instanceof Serializer ? $serializer : throw new RuntimeException('No WebAuthn serializer.');
    }

    private static function decode(string $base64url): string
    {
        return base64_decode(strtr($base64url, '-_', '+/'), true) ?: '';
    }
}
