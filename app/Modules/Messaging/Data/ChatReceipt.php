<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Data;

/** What the conversations did with a message: not theirs (no conversation), already stored, or stored now. */
enum ChatReceipt: string
{
    case NotMine = 'not_mine';
    case Duplicate = 'duplicate';
    case Stored = 'stored';
}
