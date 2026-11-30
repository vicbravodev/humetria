<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Enums;

/**
 * The boxes of «Qué atender primero», relative to the survey itself: above or below its average favorable, and weighing
 * more or less than the median weight on the main question. Below the average means worse than the other questions, not bad.
 */
enum PriorityQuadrant: string
{
    /** «Mejorar primero»: weighs much, below the average. */
    case ImproveFirst = 'improve_first';

    /** «Cuidar»: weighs much, above the average. */
    case Maintain = 'maintain';

    /** «Vigilar»: weighs little, below the average. */
    case Watch = 'watch';

    /** «Secundario»: weighs little, above the average. */
    case Secondary = 'secondary';
}
