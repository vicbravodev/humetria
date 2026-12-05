<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;

/**
 * Who last marked in this browser, kept in its session for the minutes of config/attendance.php (`punch.remember_minutes`), only
 * to offer their next step and the agreement to sign (never their marks). Marcar writes it after a signature that verified;
 * «¿No es usted?» forgets it.
 */
final class PunchMemory
{
    private const string KEY = 'attendance.person';

    public static function remember(Session $session, string $employeeId, string $key = self::KEY): void
    {
        $session->put($key, ['id' => $employeeId, 'at' => CarbonImmutable::now()->getTimestamp()]);
    }

    public static function forget(Session $session): void
    {
        $session->forget(self::KEY);
    }

    /** The person who marked here within the minutes it is kept; null for nobody, or once they are over. */
    public static function employeeId(Session $session, string $key = self::KEY): ?string
    {
        $memory = $session->get($key);
        $fresh = is_array($memory) && is_int($memory['at'] ?? null)
            && CarbonImmutable::now()->getTimestamp() - $memory['at'] < config()->integer('attendance.punch.remember_minutes') * 60;
        $id = $fresh ? $memory['id'] ?? null : null;

        return is_string($id) ? $id : null;
    }
}
