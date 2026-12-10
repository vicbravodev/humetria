<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Notifications\Enums\AppPlatform;
use App\Modules\Notifications\Enums\PushKind;
use App\Modules\Notifications\Exceptions\PushRateLimited;
use App\Modules\Notifications\Exceptions\PushUnavailable;
use App\Modules\Notifications\Models\AppPushToken;
use App\Modules\Notifications\Support\ApnsConfig;
use App\Modules\Notifications\Support\FcmConfig;
use App\Modules\Notifications\Support\PushCredentials;
use App\Modules\Notifications\Support\RetryAfter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * One notice to the installed app of one phone of the current company: to Apple (APNs) for an iPhone, to Google (FCM) for an
 * Android. Unlike the web's, these services need the text in the notice itself, so it carries the kind's fixed title and text
 * (`PushKind`) and the kind, never anything of the person, the company or the decision. A token the service says is gone is
 * forgotten; a service that says to wait (429) or fails (5xx, no answer, its credential expired) makes the job try again; any other
 * refusal is logged and left alone. The logs say the token's id and the status, never the token.
 */
final readonly class SendAppPush
{
    /** Seconds the service keeps the notice for a phone that is off, as the web's: past an hour the app shows the state when opened. */
    public const int TTL = 3600; // @pest-mutate-ignore: IncrementInteger,DecrementInteger

    public function __construct(private PushCredentials $credentials) {}

    /**
     * @throws PushRateLimited when the push service asks to wait
     * @throws PushUnavailable when it fails or does not answer
     */
    public function handle(string $tokenId, PushKind $kind): void
    {
        $token = AppPushToken::query()->find($tokenId);

        if ($token === null) {
            return;
        }

        if ($token->platform === AppPlatform::Ios) {
            $this->apple($token, $kind);
        } else {
            $this->google($token, $kind);
        }
    }

    private function apple(AppPushToken $token, PushKind $kind): void
    {
        $config = ApnsConfig::fromConfig();

        if ($config === null) {
            return;
        }

        $jwt = $this->credentials->apns($config);

        if ($jwt === null) {
            Log::warning('push.failed', ['token_id' => $token->id, 'reason' => 'invalid_keys']);

            return;
        }

        $response = $this->post(fn (): Response => Http::withOptions(['version' => 2.0])->timeout(10)->withHeaders([
            'authorization' => 'bearer '.$jwt,
            'apns-topic' => $config->bundleId,
            'apns-push-type' => 'alert',
            'apns-priority' => '10',
            'apns-expiration' => (string) (now()->getTimestamp() + self::TTL),
            'apns-collapse-id' => $kind->value,
        ])->post($config->url($token->token), [
            'aps' => ['alert' => ['title' => $kind->title(), 'body' => $kind->body()], 'sound' => 'default'],
            'kind' => $kind->value,
        ]));

        $reason = $response->json('reason');
        $reason = is_string($reason) ? $reason : null;

        if ($response->status() === 403 && $reason === 'ExpiredProviderToken') {
            $this->credentials->forgetApns($config);

            throw new PushUnavailable;
        }

        $this->settle($token, $response, $response->status() === 410 || ($response->status() === 400 && in_array($reason, ['BadDeviceToken', 'DeviceTokenNotForTopic'], true)), $reason);
    }

    private function google(AppPushToken $token, PushKind $kind): void
    {
        $config = FcmConfig::fromConfig();

        if ($config === null) {
            return;
        }

        $access = $this->credentials->fcm($config);

        if ($access === null) {
            Log::warning('push.failed', ['token_id' => $token->id, 'reason' => 'invalid_keys']);

            return;
        }

        $response = $this->post(fn (): Response => Http::timeout(10)->withToken($access)->post($config->sendUrl(), ['message' => [
            'token' => $token->token,
            'notification' => ['title' => $kind->title(), 'body' => $kind->body()],
            'data' => ['kind' => $kind->value],
            'android' => [
                'priority' => 'HIGH',
                'ttl' => self::TTL.'s',
                'collapse_key' => $kind->value,
                'notification' => ['channel_id' => 'notices', 'tag' => $kind->value],
            ],
        ]]));

        if ($response->status() === 401) {
            $this->credentials->forgetFcm($config);

            throw new PushUnavailable;
        }

        $status = $response->json('error.status');
        $status = is_string($status) ? $status : null;
        $message = $response->json('error.message');
        $gone = $response->status() === 404
            || ($response->status() === 403 && $status === 'PERMISSION_DENIED' && str_contains(is_string($message) ? $message : '', 'SenderId mismatch'))
            || ($response->status() === 400 && $status === 'INVALID_ARGUMENT' && str_contains(is_string($message) ? $message : '', 'registration token'));

        $this->settle($token, $response, $gone, $status);
    }

    /**
     * @param  callable(): Response  $send
     *
     * @throws PushUnavailable when the service does not answer
     */
    private function post(callable $send): Response
    {
        try {
            return $send();
        } catch (ConnectionException) {
            throw new PushUnavailable;
        }
    }

    private function settle(AppPushToken $token, Response $response, bool $gone, ?string $reason): void
    {
        $status = $response->status();

        if ($response->successful()) {
            $token->update(['last_success_at' => now()]);
            Log::info('push.sent', ['token_id' => $token->id]);
        } elseif ($gone) {
            $token->delete();
            Log::info('push.expired', ['token_id' => $token->id, 'status' => $status]);
        } elseif ($status === 429) {
            throw new PushRateLimited(RetryAfter::seconds($response->header('Retry-After')));
        } elseif ($status >= 500) {
            throw new PushUnavailable;
        } else {
            Log::warning('push.failed', ['token_id' => $token->id, 'status' => $status, 'reason' => $reason]);
        }
    }
}
