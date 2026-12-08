<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;

/**
 * Who last marked in this browser, kept in its session for the minutes of config/attendance.php (`punch.remember_minutes`), only
 * to offer their next step and the agreement to sign (never their marks). Marcar writes it after a signature that verified;
 * «¿No es usted?» forgets it. «Mi semana» keeps who read their week, and which week, under its own key (`WEEK`), to begin the acta
 * of their answer to that week only; «¿No es usted?» forgets that too.
 */
final class PunchMemory
{
    private const string KEY = 'attendance.person';

    /** Who read their week in «Mi semana» with their key, kept apart from Marcar: only to begin the acta of their answer. */
    public const string WEEK = 'attendance.week.person';

    public static function remember(Session $session, string $employeeId, string $key = self::KEY): void
    {
        $session->put($key, ['id' => $employeeId, 'at' => CarbonImmutable::now()->getTimestamp()]);
    }

    /** `$employeeId` read the week of `$monday` (`2026-11-02`) here with their key: only that week's answer may be begun. */
    public static function rememberWeek(Session $session, string $employeeId, string $monday): void
    {
        $session->put(self::WEEK, ['id' => $employeeId, 'at' => CarbonImmutable::now()->getTimestamp(), 'week' => $monday]);
    }

    /**
     * Who read the week of `$monday` here within the minutes it is kept; null for any other week, nobody, or once they are over.
     * `$withKey`, the person of a session opened with their key, stays its reader for as long as that session lasts.
     */
    public static function readerOf(Session $session, string $monday, ?string $withKey = null): ?string
    {
        $memory = $session->get(self::WEEK);

        if (! is_array($memory) || ($memory['week'] ?? null) !== $monday) {
            return null;
        }

        return $withKey !== null && ($memory['id'] ?? null) === $withKey ? $withKey : self::employeeId($session, self::WEEK);
    }

    public static function forget(Session $session): void
    {
        $session->forget(self::KEY);
    }

    /** «¿No es usted?»: who marked and who read their week here, both at once. */
    public static function forgetEverybody(Session $session): void
    {
        $session->forget([self::KEY, self::WEEK]);
    }

    /** The person who marked (or read their week) here within the minutes it is kept; null for nobody, or once they are over. */
    public static function employeeId(Session $session, string $key = self::KEY): ?string
    {
        $memory = $session->get($key);
        $fresh = is_array($memory) && is_int($memory['at'] ?? null)
            && CarbonImmutable::now()->getTimestamp() - $memory['at'] < config()->integer('attendance.punch.remember_minutes') * 60;
        $id = $fresh ? $memory['id'] ?? null : null;

        return is_string($id) ? $id : null;
    }
}
