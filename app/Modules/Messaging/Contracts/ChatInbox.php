<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

use App\Modules\Messaging\Data\ChatReceipt;
use App\Modules\Messaging\Data\ChatStatus;
use App\Modules\Messaging\Data\ChatTraffic;
use App\Modules\Messaging\Data\InboundChatMessage;
use DateTimeInterface;

/**
 * The conversations of the number (Conversations implements it; Messaging binds a null one). Messaging offers it every message
 * and every status it cannot place, synchronously and inside the webhook's transaction, and keeps nothing of them itself. A phone
 * without a conversation is not its: it answers NotMine and writes nothing.
 */
interface ChatInbox
{
    /** Stores the message in its conversation; Duplicate when that id was already stored. */
    public function receive(InboundChatMessage $message): ChatReceipt;

    /**
     * Applies the status to a message of a conversation: true when the message was one of its. Idempotent: the reprocessing of
     * orphans may offer the same status again.
     */
    public function status(ChatStatus $status): bool;

    /** The WhatsApp messages of the conversations sent since, and how many of them came back blocked (the automatic pause). */
    public function trafficSince(DateTimeInterface $since): ChatTraffic;

    /** A data request (ARCO): deletes the conversation of the phone; how many messages went. */
    public function forget(string $e164): int;
}
