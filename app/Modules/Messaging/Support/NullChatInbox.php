<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Support;

use App\Modules\Messaging\Contracts\ChatInbox;
use App\Modules\Messaging\Data\ChatReceipt;
use App\Modules\Messaging\Data\ChatStatus;
use App\Modules\Messaging\Data\ChatTraffic;
use App\Modules\Messaging\Data\InboundChatMessage;
use DateTimeInterface;

/** Until a module keeps conversations, no phone has one: every message and status goes the way of the notices. */
final class NullChatInbox implements ChatInbox
{
    public function receive(InboundChatMessage $message): ChatReceipt
    {
        return ChatReceipt::NotMine;
    }

    public function status(ChatStatus $status): bool
    {
        return false;
    }

    public function trafficSince(DateTimeInterface $since): ChatTraffic
    {
        return new ChatTraffic(0, 0);
    }

    public function forget(string $e164): int
    {
        return 0;
    }
}
