<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Enums;

/**
 * Why a survey does not take answers through this link now: it has not opened, it closed, this person already answered,
 * the link was cancelled, the link leads nowhere, or the company may not use the module (blocked or without it).
 */
enum UnavailableReason: string
{
    case NotOpen = 'not_open';
    case Closed = 'closed';
    case Answered = 'answered';
    case Cancelled = 'cancelled';
    case Invalid = 'invalid';
    case Suspended = 'suspended';
}
