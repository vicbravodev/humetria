<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Enums;

/**
 * How the lunch of a schedule counts toward the day (criterio 2.6, «Comida»): which part of it is time at the company's
 * disposal (art. 58) and so is worked and paid.
 */
enum LunchRule: string
{
    /** Continuous day: its half hour of rest (art. 63) is part of the day wherever it is taken (2a./J. 84/2007); the rest is not. */
    case Continuous = 'continuous';

    /** The person cannot leave the place during lunch: all of it is worked time (art. 64). */
    case OnSite = 'on_site';

    /** Discontinuous day: more than an hour the person may leave and use freely (II.1o.T. J/42): none of it is worked time. */
    case Discontinuous = 'discontinuous';

    /** The longest lunch of a continuous day: more than this, with the person free to leave, is a discontinuous one. */
    public const int CONTINUOUS_MAXIMUM = 60;

    /** The minutes of a lunch of this length that count as worked. */
    public function countedMinutes(int $lunchMinutes): int
    {
        return match ($this) {
            self::Continuous => min($lunchMinutes, 30),
            self::OnSite => $lunchMinutes,
            self::Discontinuous => 0,
        };
    }
}
