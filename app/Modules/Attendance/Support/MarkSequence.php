<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkType;
use Carbon\CarbonImmutable;

/**
 * What may follow a person's last mark at a moment: MarkType::allowedAfter, except that a day open
 * `attendance.punch.forgotten_end_hours` or more lost its end (criterio 5.2, «Salida olvidada»). Then only a new start
 * follows, and that day stays without its end for RH to correct: never its end nor a break, which would make it a day of
 * 24 hours. Marking, the screen of Marcar and a mark made without a connection read it here. A correction (RH's, or a
 * request RH approves) only gains the new start: it may still close a real day of 16 hours or more, since what passes a limit
 * is recorded, never refused (criterio 2.3).
 */
final class MarkSequence
{
    /**
     * @param  CarbonImmutable|null  $openedAt  the start of the last day, when the last mark is not its end
     * @return list<MarkType>
     */
    public static function allowed(?MarkType $last, ?CarbonImmutable $openedAt, CarbonImmutable $at, bool $correcting = false): array
    {
        if ($last === null || $last === MarkType::End || $openedAt === null || ! self::forgotten($openedAt, $at)) {
            return MarkType::allowedAfter($last);
        }

        return $correcting ? [...MarkType::allowedAfter($last), MarkType::Start] : [MarkType::Start];
    }

    /**
     * Whether marks follow one another, each at its time; as a correction reads them when `$correcting`.
     *
     * @param  iterable<array{MarkType, CarbonImmutable}>  $marks  in order of time
     */
    public static function follows(iterable $marks, bool $correcting = false): bool
    {
        return self::misfit($marks, $correcting) === null;
    }

    /**
     * The place of the first mark that does not follow the ones before it; null when they all do.
     *
     * @param  iterable<array{MarkType, CarbonImmutable}>  $marks  in order of time
     */
    public static function misfit(iterable $marks, bool $correcting = false): ?int
    {
        $last = null;
        $openedAt = null;
        $place = 0;

        foreach ($marks as [$type, $at]) {
            if (! in_array($type, self::allowed($last, $openedAt, $at, $correcting), true)) {
                return $place;
            }

            $last = $type;
            $openedAt = $type === MarkType::Start ? $at : $openedAt;
            $place++;
        }

        return null;
    }

    private static function forgotten(CarbonImmutable $openedAt, CarbonImmutable $at): bool
    {
        return $at->getTimestamp() - $openedAt->getTimestamp() >= config()->integer('attendance.punch.forgotten_end_hours') * 3600;
    }
}
