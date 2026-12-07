<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use Illuminate\Contracts\Session\Session;

/**
 * The signatures this browser began and has not completed (the agreement, an answer of the week), by pending id: who each was
 * begun for, kept in its session under `$key`. Only the last few (a retry, two taps); completing one forgets it either way, so
 * a pending id serves the browser that began it, once.
 */
final class PendingSignatures
{
    private const int KEPT = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public static function keep(Session $session, string $key, string $pendingId, string $employeeId): void
    {
        $session->put($key, array_slice([...self::pending($session, $key), $pendingId => $employeeId], -self::KEPT, null, true));
    }

    /** The person `$pendingId` was begun for in this session; it is forgotten either way. */
    public static function claim(Session $session, string $key, string $pendingId): ?string
    {
        $pending = self::pending($session, $key);
        $employeeId = $pending[$pendingId] ?? null;
        unset($pending[$pendingId]);
        $session->put($key, $pending);

        return $employeeId;
    }

    /** @return array<string, string> */
    private static function pending(Session $session, string $key): array
    {
        $pending = $session->get($key);

        return is_array($pending) ? array_filter($pending, fn (mixed $value, mixed $id): bool => is_string($id) && is_string($value), ARRAY_FILTER_USE_BOTH) : [];
    }
}
