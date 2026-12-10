<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * The Firebase service account that sends to the installed app on Android (`config('services.fcm.credentials')`, its JSON): the
 * project, the account and its key. A missing or unreadable setting never stops anything: it only turns the notices to Android
 * phones off, saying why (`push.unconfigured`).
 */
final readonly class FcmConfig
{
    private function __construct(public string $projectId, public string $clientEmail, public string $privateKey, public string $tokenUri) {}

    /** Whether anything was set for Google, without saying why not: the notifier asks before reading any phone. */
    public static function present(): bool
    {
        return filled(config('services.fcm.credentials'));
    }

    public static function fromConfig(): ?self
    {
        $json = config('services.fcm.credentials');

        if (! is_string($json) || $json === '') {
            Log::warning('push.unconfigured', ['reason' => 'fcm_missing']);

            return null;
        }

        $account = json_decode($json, true);
        $account = is_array($account) ? $account : [];
        $projectId = Arr::get($account, 'project_id');
        $clientEmail = Arr::get($account, 'client_email');
        $privateKey = Arr::get($account, 'private_key');
        $tokenUri = Arr::get($account, 'token_uri', 'https://oauth2.googleapis.com/token');

        if (! is_string($projectId) || $projectId === '' || ! is_string($clientEmail) || $clientEmail === '' || ! is_string($privateKey) || $privateKey === ''
            || ! is_string($tokenUri) || ! str_starts_with($tokenUri, 'https://')) {
            Log::warning('push.unconfigured', ['reason' => 'fcm_invalid']);

            return null;
        }

        return new self($projectId, $clientEmail, $privateKey, $tokenUri);
    }

    public function sendUrl(): string
    {
        return 'https://fcm.googleapis.com/v1/projects/'.rawurlencode($this->projectId).'/messages:send';
    }
}
