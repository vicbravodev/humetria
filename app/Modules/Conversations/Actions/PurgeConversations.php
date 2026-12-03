<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Support\ConversationFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The retention: a conversation goes, with its messages (cascade) and the folder of its files, `conversations.retention_months`
 * after its last message, on every disk its files are on. The opt-out of scope `chat` is Messaging's and stays: it is what keeps us from writing again. A
 * conversation whose files the disk kept stays whole, so nothing outlives it, and is tried again the next night.
 */
final readonly class PurgeConversations
{
    public function __construct(private ConversationFiles $files) {}

    /** @return array{conversations: int, messages: int, kept: int} */
    public function handle(): array
    {
        $cutoff = now()->subMonthsNoOverflow(config()->integer('conversations.retention_months'));
        $counts = ['conversations' => 0, 'messages' => 0, 'kept' => 0];

        foreach (Conversation::query()->where('last_message_at', '<=', $cutoff)->pluck('id') as $id) {
            // Locked and checked again: a message that arrived meanwhile keeps it, and no download lands after its folder went.
            DB::transaction(function () use ($id, $cutoff, &$counts): void {
                $conversation = Conversation::query()->whereKey($id)->where('last_message_at', '<=', $cutoff)->lockForUpdate()->first();

                if ($conversation === null) {
                    return;
                }

                if (! $this->files->deleteFolder($conversation)) {
                    $counts['kept']++;

                    return;
                }

                $counts['messages'] += $conversation->messages()->count();
                $conversation->delete();
                $counts['conversations']++;
            });
        }

        Log::info('conversations.purged', $counts);

        return $counts;
    }
}
