<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Actions\RecordAudit;
use App\Modules\Conversations\Models\Conversation;
use Illuminate\Support\Facades\Log;

/**
 * Someone of the staff opened the conversation: it is read, the team may be told again of the next message, and the audit
 * keeps who opened it, once per opening.
 */
final readonly class OpenConversation
{
    public function __construct(private ReadConversation $read, private RecordAudit $recordAudit) {}

    public function handle(Conversation $conversation, int $userId): void
    {
        $this->read->handle($conversation);
        Conversation::query()->whereKey($conversation->id)->update(['team_notified_at' => null]);

        Log::info('conversation.opened', ['conversation_id' => $conversation->id, 'user_id' => $userId]);
        $this->recordAudit->handle('conversation.opened', $conversation);
    }
}
