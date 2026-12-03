<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Enums;

/** Where a message stands with Meta; it only moves forward, and failed only before delivered. */
enum MessageStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';
}
