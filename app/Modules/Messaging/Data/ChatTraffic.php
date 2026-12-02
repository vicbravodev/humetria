<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Data;

/** The WhatsApp messages of the conversations in a window: how many went out and how many came back blocked or as spam. */
final readonly class ChatTraffic
{
    public function __construct(public int $sent, public int $blockedByMeta) {}
}
