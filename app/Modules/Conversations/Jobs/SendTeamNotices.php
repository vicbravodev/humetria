<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Jobs;

use App\Models\User;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\StaffNotificationPreference;
use App\Modules\Conversations\Notifications\NewConversationMessage;
use App\Modules\Demos\Contracts\DemoLeads;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the team a conversation has a new message: the owner of its demo request and the superadmins or, without an owner, the
 * superadmins and support; only whoever still attends conversations, each by the channels they keep on. Only its conversation
 * travels. It only queues: each email and each WhatsApp notice goes, and retries or not, on its own. Once only: run again, it
 * would tell everybody twice; if it fails, it frees the claim.
 */
final class SendTeamNotices implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(public readonly string $conversationId)
    {
        // With the rest of the number's sends, never behind a file download of the conversations.
        $this->onQueue('whatsapp');
    }

    /** The template that tells a person of the staff, by WhatsApp, which company wrote. */
    public const string TEMPLATE = 'team_new_message_v1';

    public function handle(DemoLeads $leads, WhatsAppChat $chat): void
    {
        $conversation = Conversation::query()->find($this->conversationId);

        if ($conversation === null) {
            return;
        }

        $recipients = $this->recipients($leads->find($conversation->demo_request_id)?->ownerUserId);
        $preferences = StaffNotificationPreference::query()->whereIn('user_id', $recipients->modelKeys())->get()->keyBy('user_id');
        // Without a row, the defaults: email on.
        $mailed = $recipients->reject(fn (User $user): bool => $preferences->get($user->id)?->email === false);

        // Everything is read before the first notice is queued: a read that breaks leaves nothing out for failed() to repeat.
        // The WhatsApp notices go one job per person, each with its own send: a slow Meta never makes this job outlive its queue.
        $on = $chat->available() && $chat->templateEnabled(self::TEMPLATE);
        $whatsApp = $preferences->filter(fn (StaffNotificationPreference $preference): bool => $on && $preference->whatsapp && $preference->whatsapp_phone !== null);

        Notification::send($mailed, new NewConversationMessage($conversation->company, $conversation->id));
        Log::info('conversation.team_notice_sent', ['conversation_id' => $conversation->id, 'channel' => 'email', 'recipients' => $mailed->count()]);

        foreach ($whatsApp as $preference) {
            SendTeamWhatsAppNotice::dispatch($conversation->id, $preference->user_id)->afterCommit();
            Log::info('conversation.team_notice_queued', ['conversation_id' => $conversation->id, 'channel' => 'whatsapp', 'user_id' => $preference->user_id]);
        }
    }

    /**
     * Its only attempt broke (or timed out) before the notices went: the claim is freed, so the next message tells the team
     * instead of nobody hearing of it until someone opens the conversation.
     */
    public function failed(): void
    {
        Conversation::query()->whereKey($this->conversationId)->update(['team_notified_at' => null]);
        Log::warning('conversation.team_notice_released', ['conversation_id' => $this->conversationId]);
    }

    /** @return Collection<int, User> */
    private function recipients(?int $ownerId): Collection
    {
        $roles = $ownerId === null ? [User::SUPERADMIN, User::SUPPORT] : [User::SUPERADMIN];
        // The platform roles belong to no company: read outside whichever one a job before left this worker in, then back.
        $team = getPermissionsTeamId();
        setPermissionsTeamId(null);

        try {
            $staff = User::query()->role($roles)->when($ownerId !== null, fn (Builder $query): Builder => $query->orWhereKey($ownerId))->get();
        } finally {
            setPermissionsTeamId($team);
        }

        return $staff->filter(fn (User $user): bool => Gate::forUser($user)->allows('attend-conversations'))->values();
    }
}
