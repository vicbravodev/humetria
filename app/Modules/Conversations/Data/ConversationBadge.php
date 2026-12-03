<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Data;

/**
 * The conversation of a demo request, as its screen shows it: `conversationId` when it has one, with its `unread` messages; without
 * one, `refusal` says why «Escribir por WhatsApp» cannot start it now (null when it can).
 */
final readonly class ConversationBadge
{
    public function __construct(
        public ?string $conversationId,
        public int $unread,
        public ?string $refusal,
    ) {}

    /** @return array{id: string|null, unread: int, refusal: string|null} */
    public function toArray(): array
    {
        return ['id' => $this->conversationId, 'unread' => $this->unread, 'refusal' => $this->refusal];
    }
}
