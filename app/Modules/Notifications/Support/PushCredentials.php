<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Support;

use App\Modules\Notifications\Exceptions\PushUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * What each push service of the installed app takes as its credential, kept while it holds: Apple's provider token (a JWT signed
 * with the .p8 key, good for an hour; Apple refuses one renewed more often than every 20 minutes, so it is kept 50) and Google's
 * access token (traded for a JWT signed with the service account's key, kept until five minutes before it ends). Null when the key
 * is not a key: nothing to retry until someone fixes the setting.
 */
final readonly class PushCredentials
{
    /** Minutes Apple's provider token is kept: between Apple's 20 and 60. */
    public const int APNS_MINUTES = 50; // @pest-mutate-ignore: IncrementInteger,DecrementInteger

    public function apns(ApnsConfig $config): ?string
    {
        $key = 'push.apns.'.$config->keyId;
        $cached = Cache::get($key);

        if (is_string($cached)) {
            return $cached;
        }

        $token = Jwt::es256(['kid' => $config->keyId], ['iss' => $config->teamId, 'iat' => now()->getTimestamp()], $config->privateKey);

        if ($token !== null) {
            Cache::put($key, $token, now()->addMinutes(self::APNS_MINUTES));
        }

        return $token;
    }

    /** Apple said the token it was given is no longer good: the next notice signs a new one. */
    public function forgetApns(ApnsConfig $config): void
    {
        Cache::forget('push.apns.'.$config->keyId);
    }

    /**
     * @throws PushUnavailable when Google does not give the access token
     */
    public function fcm(FcmConfig $config): ?string
    {
        $key = 'push.fcm.'.hash('sha256', $config->clientEmail);
        $cached = Cache::get($key);

        if (is_string($cached)) {
            return $cached;
        }

        $now = now()->getTimestamp();
        $assertion = Jwt::rs256([
            'iss' => $config->clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => $config->tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ], $config->privateKey);

        if ($assertion === null) {
            return null;
        }

        try {
            $response = Http::asForm()->timeout(10)->post($config->tokenUri, ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $assertion]);
        } catch (ConnectionException) {
            throw new PushUnavailable;
        }

        $token = $response->json('access_token');
        $seconds = $response->json('expires_in');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new PushUnavailable;
        }

        Cache::put($key, $token, now()->addSeconds(max(60, (is_int($seconds) ? $seconds : 3600) - 300)));

        return $token;
    }

    /** Google refused the access token it gave: the next notice asks for a new one. */
    public function forgetFcm(FcmConfig $config): void
    {
        Cache::forget('push.fcm.'.hash('sha256', $config->clientEmail));
    }
}
