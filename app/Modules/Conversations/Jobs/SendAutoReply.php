<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Jobs;

use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Support\Outbox;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\SendOutcome;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * The reply a tapped button of the first template gets by itself. Only its message travels. Once only: a send whose outcome is
 * uncertain must not reach the person twice, and the staff can retry a failed one from the console.
 */
final class SendAutoReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(public readonly string $messageId)
    {
        // With the service replies of the number, never behind a file download of the conversations.
        $this->onQueue('whatsapp');
    }

    public function handle(WhatsAppChat $chat, Outbox $outbox): void
    {
        $message = ConversationMessage::query()->with('conversation')->find($this->messageId);

        if ($message === null || $message->status !== MessageStatus::Pending) {
            return;
        }

        $phone = $message->conversation->phone;
        $outcome = match (true) {
            ! $chat->available() => SendOutcome::failed(FailureCause::Paused),
            $chat->optedOut($phone) => SendOutcome::failed(FailureCause::OptedOut),
            default => $chat->text($phone, $message->body ?? '', $message->callbackId()),
        };

        $outbox->keep($message, $outcome);

        Log::info($outcome->isAccepted() ? 'conversation.auto_reply_sent' : 'conversation.auto_reply_failed', [
            'conversation_id' => $message->conversation_id, 'message_id' => $message->id, 'cause' => $outcome->cause?->value,
        ]);
    }

    /** Its only attempt broke (or timed out): it must not stay pending; whether it reached the person is unknown, so only by hand. */
    public function failed(): void
    {
        $failed = ConversationMessage::query()->whereKey($this->messageId)->where('status', MessageStatus::Pending)
            ->update(['status' => MessageStatus::Failed, 'failure_cause' => FailureCause::UnknownError]);

        if ($failed > 0) {
            Log::warning('conversation.auto_reply_failed', ['message_id' => $this->messageId, 'cause' => FailureCause::UnknownError->value]);
        }
    }
}
