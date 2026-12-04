<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use ParagonIE\ConstantTime\Base64UrlSafe;

/**
 * The challenges the app signs: 32 random bytes, good once and for their time, tied to the current company and to what they
 * were issued for (`register:{link}` or `session:{phone}`). The cache keeps only hashes.
 */
final readonly class AppChallenges
{
    public function __construct(private CurrentTenant $tenant) {}

    /** @return array{challenge: string, expiresAt: CarbonImmutable} */
    public function issue(string $subject, int $seconds): array
    {
        $challenge = Base64UrlSafe::encodeUnpadded(random_bytes(32));
        $expiresAt = CarbonImmutable::now()->addSeconds($seconds);
        Cache::put($this->key($subject, $challenge), true, $expiresAt);

        return ['challenge' => $challenge, 'expiresAt' => $expiresAt];
    }

    /** The 32 bytes of the challenge when it was issued for `$subject` and is still good; it is spent. Null otherwise. */
    public function take(string $subject, string $challenge): ?string
    {
        $key = $this->key($subject, $challenge);

        // `forget` answers whether this call removed it: of two at once, one takes the challenge.
        return Cache::has($key) && Cache::forget($key) ? Base64UrlSafe::decodeNoPadding($challenge) : null;
    }

    private function key(string $subject, string $challenge): string
    {
        return 'worker-app-challenge:'.$this->tenant->id().':'.hash('sha256', $subject).':'.hash('sha256', $challenge);
    }
}
