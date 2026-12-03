<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Enums;

/** Who wrote a message: the person (inbound) or the staff (outbound). */
enum MessageDirection: string
{
    case Inbound = 'inbound';
    case Outbound = 'outbound';
}
