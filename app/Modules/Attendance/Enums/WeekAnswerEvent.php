<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Enums;

/** What happened to a person's answer about a week (criterio 5.4, «Lo que respondió cada persona»). */
enum WeekAnswerEvent: string
{
    case Confirmed = 'confirmed';
    case Disputed = 'disputed';
    case Resolved = 'resolved';
    case Reopened = 'reopened';
}
