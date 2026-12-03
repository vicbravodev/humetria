<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Modules\Conversations\Jobs\SendTeamNotices;
use App\Modules\Conversations\Models\Conversation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * The person wrote: the team hears of it once per conversation, until someone opens it (OpenConversation re-arms it). The claim
 * is one conditional update, so two webhooks at once, each holding the conversation as it was, tell the team once.
 */
final class NotifyTeam
{
    public function handle(Conversation $conversation): void
    {
        $claimed = Conversation::query()->whereKey($conversation->id)->whereNull('team_notified_at')->update(['team_notified_at' => Carbon::now()]);

        if ($claimed === 0) {
            return;
        }

        SendTeamNotices::dispatch($conversation->id)->afterCommit();
        Log::info('conversation.team_notice_queued', ['conversation_id' => $conversation->id]);
    }
}
