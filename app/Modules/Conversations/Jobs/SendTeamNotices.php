<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Jobs;

use App\Models\User;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\StaffNotificationPreference;
use App\Modules\Conversations\Notifications\NewConversationMessage;
use App\Modules\Demos\Contracts\DemoLeads;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\ChatStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Tells the team a conversation has a new message: the owner of its demo request and the superadmins or, without an owner, the
 * superadmins and support; only whoever still attends conversations, each by the channels they keep on. Only its conversation
 * travels. Once only: run again, it would tell everybody twice; each email retries on its own.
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

        Notification::send($mailed, new NewConversationMessage($conversation->company, $conversation->id));
        Log::info('conversation.team_notice_sent', ['conversation_id' => $conversation->id, 'channel' => 'email', 'recipients' => $mailed->count()]);

        // Only on: the template approved, WhatsApp neither off nor paused. Each costs, so a phone that opted out gets nothing.
        if (! $chat->available() || ! $chat->templateEnabled(self::TEMPLATE)) {
            return;
        }

        foreach ($preferences as $preference) {
            $phone = $preference->whatsapp_phone;

            if ($preference->whatsapp && $phone !== null && ! $chat->optedOut($phone)) {
                $this->whatsApp($chat, $conversation, $preference->user_id, $phone);
            }
        }
    }

    private function whatsApp(WhatsAppChat $chat, Conversation $conversation, int $userId, string $phone): void
    {
        // A team send: the statuses Meta reports of it are ignored, as no message of a conversation.
        $outcome = $chat->template($phone, self::TEMPLATE, [$conversation->company], ChatStatus::TEAM_CALLBACK_PREFIX.Str::uuid()->toString());

        Log::info($outcome->isAccepted() ? 'conversation.team_notice_sent' : 'conversation.team_notice_failed', [
            'conversation_id' => $conversation->id, 'channel' => 'whatsapp', 'user_id' => $userId, 'cause' => $outcome->cause?->value,
        ]);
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
