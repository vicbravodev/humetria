<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The ticket of the next step at the center's tablet (criterio 5.5: the screen remembers nobody): random, handed out only after a
 * badge and its PIN verified, kept by its hash alone, bound to the screen and the badge, good once and for
 * `attendance.kiosk_badge.ticket_seconds`. Spending it is atomic: of two requests with the same ticket only one gets its badge.
 */
final class KioskTicket
{
    public static function issue(string $kioskId, string $badgeId): string
    {
        $ticket = Str::random(40);
        Cache::put(self::key($ticket), ['kiosk' => $kioskId, 'badge' => $badgeId], self::seconds());

        return $ticket;
    }

    /** The badge of the ticket, spent now, when it is good at this screen; null otherwise. */
    public static function spend(string $ticket, string $kioskId): ?string
    {
        $key = self::key($ticket);
        $held = Cache::get($key);

        if (! is_array($held) || ($held['kiosk'] ?? null) !== $kioskId || ! is_string($held['badge'] ?? null) || ! Cache::add($key.':spent', true, self::seconds())) {
            return null;
        }

        Cache::forget($key);

        return $held['badge'];
    }

    private static function key(string $ticket): string
    {
        return 'attendance:kiosk-ticket:'.hash('sha256', $ticket);
    }

    private static function seconds(): int
    {
        return config()->integer('attendance.kiosk_badge.ticket_seconds');
    }
}
