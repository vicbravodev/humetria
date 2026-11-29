<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google's Indexing API, as a service account: a JWT signed with its key (RS256, openssl) is traded for a token, which
 * carries the notification. No library: two requests.
 */
final readonly class GoogleJobIndex implements JobIndex
{
    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const string PUBLISH_URL = 'https://indexing.googleapis.com/v3/urlNotifications:publish';

    private const string SCOPE = 'https://www.googleapis.com/auth/indexing';

    public function __construct(private string $clientEmail, private string $privateKey) {}

    /**
     * The service account in the JSON key Google gives; null when it is not one (empty, not JSON, without its email or key).
     */
    public static function fromCredentials(mixed $json): ?self
    {
        $key = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($key) || ! is_string($key['client_email'] ?? null) || ! is_string($key['private_key'] ?? null)) {
            return null;
        }

        return new self($key['client_email'], $key['private_key']);
    }

    public function published(string $url): void
    {
        $this->notify($url, 'URL_UPDATED');
    }

    public function removed(string $url): void
    {
        $this->notify($url, 'URL_DELETED');
    }

    // ponytail: a new token per notification; a vacancy opens or closes a few times a day. Cache it (55 min) if that grows.
    private function notify(string $url, string $type): void
    {
        $token = Http::asForm()->post(self::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $this->assertion(),
        ])->throw()->json('access_token');

        if (! is_string($token)) {
            throw new RuntimeException('Google gave no access token.');
        }

        Http::withToken($token)->post(self::PUBLISH_URL, ['url' => $url, 'type' => $type])->throw();
    }

    private function assertion(): string
    {
        $now = time();
        $unsigned = self::encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.self::encode([
            'iss' => $this->clientEmail,
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ]);

        if (! openssl_sign($unsigned, $signature, $this->privateKey, OPENSSL_ALGO_SHA256) || ! is_string($signature)) {
            throw new RuntimeException('The service account key could not sign.');
        }

        return $unsigned.'.'.self::base64Url($signature);
    }

    /** @param  array<string, string|int>  $part */
    private static function encode(array $part): string
    {
        return self::base64Url(json_encode($part, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
