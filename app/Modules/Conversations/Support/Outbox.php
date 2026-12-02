<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Support;

use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Enums\SendKind;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\SendOutcome;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * How a message of the staff goes out: written pending inside the caller's transaction (under the conversation's lock), sent
 * after it committed and outside any lock, and its outcome kept without taking back a status Meta gave it meanwhile.
 */
final readonly class Outbox
{
    public function __construct(private WhatsAppChat $chat) {}

    /** The template of `kind`, pending, written by the person of the staff; it becomes the conversation's last template. */
    public function pendingTemplate(Conversation $conversation, SendKind $kind, int $userId): ConversationMessage
    {
        $now = Carbon::now();
        $conversation->last_template_at = $now;
        $conversation->last_message_at = $now;
        $conversation->save();

        return $conversation->messages()->create([
            'direction' => MessageDirection::Outbound,
            'type' => MessageType::Template,
            'template' => $kind->template(),
            'status' => MessageStatus::Pending,
            'sent_by_user_id' => $userId,
            'occurred_at' => $now,
        ]);
    }

    /** Call only after the pending template committed: the name and the company of the conversation fill its variables. */
    public function sendTemplate(Conversation $conversation, ConversationMessage $message): void
    {
        try {
            $outcome = $this->chat->template($conversation->phone, $message->template ?? '', [$conversation->contact_name, $conversation->company], $message->id);
        } catch (Throwable $e) {
            // Whether it reached the person is unknown: failed, never pending (a pending one counts as sent), so only by hand.
            $this->keep($message->id, SendOutcome::failed(FailureCause::UnknownError));
            Log::warning('conversation.template_failed', ['conversation_id' => $conversation->id, 'message_id' => $message->id, 'template' => $message->template, 'cause' => FailureCause::UnknownError->value]);

            throw $e;
        }

        $this->keep($message->id, $outcome);

        Log::info($outcome->isAccepted() ? 'conversation.template_sent' : 'conversation.template_failed', [
            'conversation_id' => $conversation->id, 'message_id' => $message->id, 'template' => $message->template, 'cause' => $outcome->cause?->value,
        ]);
    }

    /**
     * A status of Meta may have arrived (by our id) while the send was out: it is never taken back. How Meta reads the phone is
     * kept apart, after the message's lock, so this never holds a message and then waits for its conversation.
     */
    public function keep(string $messageId, SendOutcome $outcome): void
    {
        $conversationId = DB::transaction(function () use ($messageId, $outcome): string {
            $message = ConversationMessage::query()->lockForUpdate()->findOrFail($messageId);
            $message->provider_message_id ??= $outcome->providerMessageId;

            if ($message->status === MessageStatus::Pending) {
                $message->status = $outcome->isAccepted() ? MessageStatus::Sent : MessageStatus::Failed;
                $message->failure_cause = $outcome->cause;
            }

            $message->save();

            return $message->conversation_id;
        });

        if ($outcome->recipientWaId !== null) {
            Conversation::query()->whereKey($conversationId)->update(['wa_id' => $outcome->recipientWaId]);
        }
    }
}
