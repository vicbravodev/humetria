<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Support;

use App\Modules\Notifications\Exceptions\PushUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The POST to Apple's or Google's push service, by the HTTP client of Laravel (`Http::fake()` covers it). Apple asks for HTTP/2.
 */
final class PushHttp
{
    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $json
     *
     * @throws PushUnavailable when the service does not answer
     */
    public function post(string $url, array $headers, array $json, bool $http2 = false): PushAnswer
    {
        try {
            $response = Http::withOptions($http2 ? ['version' => 2.0] : [])->timeout(10)->withHeaders($headers)->post($url, $json);
        } catch (ConnectionException) {
            throw new PushUnavailable;
        }

        $body = $response->json();

        return new PushAnswer($response->status(), is_array($body) ? $body : [], $response->header('Retry-After'));
    }
}
