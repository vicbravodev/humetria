<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Support;

/** How long a push service that answered 429 asked to wait. */
final class RetryAfter
{
    /** Its `Retry-After`, in seconds or as an HTTP date: 60 when it does not say, and always between 1 and 3600. */
    public static function seconds(string $header): int
    {
        $header = trim($header);

        if (preg_match('/^-?\d+$/', $header) === 1) {
            $seconds = (int) $header;
        } else {
            $at = $header === '' ? false : strtotime($header);
            $seconds = $at === false ? 60 : $at - now()->getTimestamp();
        }

        return max(1, min(3600, $seconds));
    }
}
