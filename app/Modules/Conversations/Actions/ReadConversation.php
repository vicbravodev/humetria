<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use Illuminate\Support\Facades\Log;

/**
 * Someone of the staff saw the conversation: nothing is unread, and the person's newest message is marked read in WhatsApp
 * (best effort). The open screen calls it on every new message, so it asks Meta only when something was unread. No audit.
 */
final readonly class ReadConversation
{
    public function __construct(private WhatsAppChat $chat) {}

    public function handle(Conversation $conversation): void
    {
        if (Conversation::query()->whereKey($conversation->id)->where('unread_count', '>', 0)->update(['unread_count' => 0]) === 0) {
            return;
        }

        $newest = $conversation->messages()->where('direction', MessageDirection::Inbound)->latest('occurred_at')->value('provider_message_id');

        if (is_string($newest)) {
            $this->chat->markRead($newest);
        }

        Log::info('conversation.read', ['conversation_id' => $conversation->id]);
    }
}
