<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Enums;

/** The tabs of the list: every conversation, those with messages nobody read, and those whose last message is the person's. */
enum InboxView: string
{
    case All = 'all';
    case Unread = 'unread';
    case Unanswered = 'unanswered';
}
