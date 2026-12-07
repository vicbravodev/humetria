<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cookie;
use JsonException;

/**
 * Who this phone remembers, in a cookie of the company's path (`/me/{slug}`) for 30 days, encrypted by EncryptCookies and httpOnly:
 * the person, the key their session opened with and when it was left. It only greets (KeySignIn::remembered checks it each time);
 * it never opens a session. Every session opened by key leaves it; «No soy» and «Salir» forget it.
 */
final readonly class KnownPerson
{
    public const string COOKIE = 'worker_known';

    public const int DAYS = 30;

    public function __construct(
        public string $tenantId,
        public string $employeeId,
        public string $credentialId,
        public CarbonImmutable $issuedAt,
    ) {}

    public function remember(string $slug): void
    {
        $value = json_encode(['t' => $this->tenantId, 'e' => $this->employeeId, 'k' => $this->credentialId, 'at' => $this->issuedAt->getTimestamp()], JSON_THROW_ON_ERROR);
        Cookie::queue(Cookie::make(self::COOKIE, $value, self::DAYS * 24 * 60, self::path($slug)));
    }

    public static function forget(string $slug): void
    {
        Cookie::queue(Cookie::forget(self::COOKIE, self::path($slug)));
    }

    /** The cookie the browser sent, while it is under 30 days old; null for none or one that is not ours. */
    public static function read(): ?self
    {
        $raw = request()->cookie(self::COOKIE);

        try {
            $data = is_string($raw) ? json_decode($raw, true, 4, JSON_THROW_ON_ERROR) : null;
        } catch (JsonException) {
            return null;
        }

        if (! is_array($data) || ! is_string($data['t'] ?? null) || ! is_string($data['e'] ?? null) || ! is_string($data['k'] ?? null) || ! is_int($data['at'] ?? null)) {
            return null;
        }

        $issuedAt = CarbonImmutable::createFromTimestamp($data['at']);

        return $issuedAt->addDays(self::DAYS)->gt(CarbonImmutable::now()) ? new self($data['t'], $data['e'], $data['k'], $issuedAt) : null;
    }

    private static function path(string $slug): string
    {
        return '/me/'.$slug;
    }
}
