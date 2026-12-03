<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Jobs;

use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\StaffNotificationPreference;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\ChatStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Tells one person of the staff, by WhatsApp, that a conversation has a new message: one job per person, so a slow or failing
 * send holds up nobody else. Only ids travel; the phone is read when it goes out. Once only: a send whose outcome is uncertain
 * must not reach the person twice.
 */
final class SendTeamWhatsAppNotice implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(public readonly string $conversationId, public readonly int $userId)
    {
        // With the rest of the number's sends, never behind a file download of the conversations.
        $this->onQueue('whatsapp');
    }

    public function handle(WhatsAppChat $chat): void
    {
        $conversation = Conversation::query()->find($this->conversationId);
        $phone = StaffNotificationPreference::query()->where('user_id', $this->userId)->where('whatsapp', true)->value('whatsapp_phone');

        // Only on: the template approved, WhatsApp neither off nor paused. Each costs, so a phone that opted out gets nothing.
        if ($conversation === null || ! is_string($phone) || ! $chat->available() || ! $chat->templateEnabled(SendTeamNotices::TEMPLATE) || $chat->optedOut($phone)) {
            return;
        }

        // A team send: the statuses Meta reports of it are ignored, as no message of a conversation.
        $outcome = $chat->template($phone, SendTeamNotices::TEMPLATE, [$conversation->company], ChatStatus::TEAM_CALLBACK_PREFIX.Str::uuid()->toString());

        Log::info($outcome->isAccepted() ? 'conversation.team_notice_sent' : 'conversation.team_notice_failed', [
            'conversation_id' => $conversation->id, 'channel' => 'whatsapp', 'user_id' => $this->userId, 'cause' => $outcome->cause?->value,
        ]);
    }
}
