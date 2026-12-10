<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Support;

use OpenSSLAsymmetricKey;

/**
 * The signed tokens the push services ask for, made with OpenSSL: ES256 for Apple's provider token (its .p8 key) and RS256 for
 * the assertion Google trades for an access token (its service account's key). Null when the key is not a key of that kind.
 */
final class Jwt
{
    /**
     * @param  array<string, string>  $header
     * @param  array<string, string|int>  $claims
     */
    public static function es256(array $header, array $claims, string $pem): ?string
    {
        $input = self::input(['alg' => 'ES256', 'typ' => 'JWT', ...$header], $claims);
        $key = self::key($pem, OPENSSL_KEYTYPE_EC);

        if ($key === null || ! openssl_sign($input, $der, $key, OPENSSL_ALGO_SHA256) || ! is_string($der)) {
            return null;
        }

        return $input.'.'.self::url(self::raw($der));
    }

    /**
     * @param  array<string, string|int>  $claims
     */
    public static function rs256(array $claims, string $pem): ?string
    {
        $input = self::input(['alg' => 'RS256', 'typ' => 'JWT'], $claims);
        $key = self::key($pem, OPENSSL_KEYTYPE_RSA);

        if ($key === null || ! openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256) || ! is_string($signature)) {
            return null;
        }

        return $input.'.'.self::url($signature);
    }

    /** The private key in `$pem`, when it is one of `$type`. */
    private static function key(string $pem, int $type): ?OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_private($pem);
        $details = $key === false ? false : openssl_pkey_get_details($key);

        return $key !== false && $details !== false && $details['type'] === $type ? $key : null;
    }

    /**
     * @param  array<string, string>  $header
     * @param  array<string, string|int>  $claims
     */
    private static function input(array $header, array $claims): string
    {
        return self::url(json_encode($header, JSON_THROW_ON_ERROR)).'.'.self::url(json_encode($claims, JSON_THROW_ON_ERROR));
    }

    /** OpenSSL signs P-256 as DER (a sequence of two integers); a JWT wants r and s as 32 bytes each, one after the other. */
    private static function raw(string $der): string
    {
        $rLength = ord($der[3]);
        $r = substr($der, 4, $rLength);
        $s = substr($der, 6 + $rLength, ord($der[5 + $rLength]));

        return self::fixed($r).self::fixed($s);
    }

    private static function fixed(string $integer): string
    {
        return str_pad(ltrim($integer, "\0"), 32, "\0", STR_PAD_LEFT);
    }

    private static function url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
