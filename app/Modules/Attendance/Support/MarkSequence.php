<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkType;
use Carbon\CarbonImmutable;

/**
 * What may follow a person's last mark at a moment: MarkType::allowedAfter, except that a day open
 * `attendance.punch.forgotten_end_hours` or more lost its end (criterio 5.2, «Salida olvidada»). Then only a new start
 * follows, and that day stays without its end for RH to correct: never its end nor a break, which would make it a day of
 * 24 hours. Marking, the screen of Marcar, a mark made without a connection and a correction all read it here.
 */
final class MarkSequence
{
    /**
     * @param  CarbonImmutable|null  $openedAt  the start of the last day, when the last mark is not its end
     * @return list<MarkType>
     */
    public static function allowed(?MarkType $last, ?CarbonImmutable $openedAt, CarbonImmutable $at): array
    {
        return $last !== null && $last !== MarkType::End && $openedAt !== null && self::forgotten($openedAt, $at)
            ? [MarkType::Start]
            : MarkType::allowedAfter($last);
    }

    /**
     * Whether marks follow one another, each at its time.
     *
     * @param  iterable<array{MarkType, CarbonImmutable}>  $marks  in order of time
     */
    public static function follows(iterable $marks): bool
    {
        $last = null;
        $openedAt = null;

        foreach ($marks as [$type, $at]) {
            if (! in_array($type, self::allowed($last, $openedAt, $at), true)) {
                return false;
            }

            $last = $type;
            $openedAt = $type === MarkType::Start ? $at : $openedAt;
        }

        return true;
    }

    private static function forgotten(CarbonImmutable $openedAt, CarbonImmutable $at): bool
    {
        return $at->getTimestamp() - $openedAt->getTimestamp() >= config()->integer('attendance.punch.forgotten_end_hours') * 3600;
    }
}
