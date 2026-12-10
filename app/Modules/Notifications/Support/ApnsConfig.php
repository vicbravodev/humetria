<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Support;

use Illuminate\Support\Facades\Log;

/**
 * The key Apple gave to send to the installed app on iPhones (`config('services.apns')`): its id, the team's, the .p8 key itself,
 * the app's bundle and which of Apple's two services (production for the stores and TestFlight, sandbox for an app built from
 * Xcode). A missing setting never stops anything: it only turns the notices to iPhones off, saying why (`push.unconfigured`).
 */
final readonly class ApnsConfig
{
    private function __construct(public string $keyId, public string $teamId, public string $privateKey, public string $bundleId, public bool $sandbox) {}

    /** Whether anything was set for Apple, without saying why not: the notifier asks before reading any phone. */
    public static function present(): bool
    {
        return filled(config('services.apns.private_key'));
    }

    public static function fromConfig(): ?self
    {
        $keyId = config('services.apns.key_id');
        $teamId = config('services.apns.team_id');
        $privateKey = config('services.apns.private_key');
        $bundleId = config('services.apns.bundle_id');

        if (! is_string($keyId) || $keyId === '' || ! is_string($teamId) || $teamId === '' || ! is_string($privateKey) || $privateKey === '' || ! is_string($bundleId) || $bundleId === '') {
            Log::warning('push.unconfigured', ['reason' => 'apns_missing']);

            return null;
        }

        // A key pasted in one line keeps its breaks as the two characters \n.
        return new self($keyId, $teamId, str_replace('\n', "\n", $privateKey), $bundleId, config('services.apns.environment') === 'sandbox');
    }

    /** Where a notice to one iPhone goes. */
    public function url(string $token): string
    {
        return ($this->sandbox ? 'https://api.sandbox.push.apple.com' : 'https://api.push.apple.com').'/3/device/'.$token;
    }
}
