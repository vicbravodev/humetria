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
use App\Modules\Messaging\Data\ChatMediaFile;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\SendOutcome;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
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
        $conversation->last_template_at = Carbon::now();

        return $this->pending($conversation, ['type' => MessageType::Template, 'template' => $kind->template()], $userId);
    }

    /**
     * A text or a file, pending, written by the person of the staff; it becomes the conversation's last message.
     *
     * @param  array<model-property<ConversationMessage>, mixed>  $attributes
     */
    public function pending(Conversation $conversation, array $attributes, int $userId): ConversationMessage
    {
        $now = Carbon::now();
        $conversation->last_message_at = $now;
        $conversation->save();

        return $conversation->messages()->create([
            ...$attributes,
            'direction' => MessageDirection::Outbound,
            'status' => MessageStatus::Pending,
            'sent_by_user_id' => $userId,
            'occurred_at' => $now,
        ]);
    }

    /** Call only after the pending message committed: the name and the company of the conversation fill a template's variables. */
    public function send(Conversation $conversation, ConversationMessage $message): void
    {
        $event = $message->type === MessageType::Template ? 'conversation.template_' : 'conversation.message_';
        $context = ['conversation_id' => $conversation->id, 'message_id' => $message->id, 'type' => $message->type->value, 'template' => $message->template];

        try {
            $outcome = match ($message->type) {
                MessageType::Template => $this->chat->template($conversation->phone, $message->template ?? '', [$conversation->contact_name, $conversation->company], $message->callbackId()),
                MessageType::Text => $this->chat->text($conversation->phone, $message->body ?? '', $message->callbackId()),
                default => $this->sendFile($conversation, $message),
            };
        } catch (Throwable $e) {
            // Whether it reached the person is unknown: failed, never pending (a pending one counts as sent), so only by hand.
            $this->keep($message, SendOutcome::failed(FailureCause::UnknownError));
            Log::warning($event.'failed', [...$context, 'cause' => FailureCause::UnknownError->value]);

            throw $e;
        }

        $this->keep($message, $outcome);

        Log::info($event.($outcome->isAccepted() ? 'sent' : 'failed'), [...$context, 'cause' => $outcome->cause?->value]);
    }

    /** The chat takes only a local file: the kept one is copied to a temporary file that never stays. */
    private function sendFile(Conversation $conversation, ConversationMessage $message): SendOutcome
    {
        $temporary = sys_get_temp_dir().'/conversation-send-'.Str::uuid()->toString();
        $stream = Storage::disk($message->file_disk ?? '')->readStream($message->file_path ?? '');

        try {
            if ($stream === null || file_put_contents($temporary, $stream) === false) {
                throw new RuntimeException('The file of the message could not be read from its disk.');
            }

            return $this->chat->media($conversation->phone, new ChatMediaFile($temporary, $message->file_mime ?? '', $message->file_name ?? '', $message->file_size ?? 0), $message->callbackId(), $message->body);
        } finally {
            if ($stream !== null) {
                fclose($stream);
            }

            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /**
     * A status of Meta may have arrived (by our id) while the send was out: it is never taken back. How Meta reads the phone is
     * kept apart, after the message's lock, so this never holds a message and then waits for its conversation. A send of the
     * staff that Meta took answers the person, unless the person wrote again meanwhile or Meta already failed it; an automatic
     * one answers nobody. An answer to a send that a retry already replaced is not kept.
     *
     * @param  ConversationMessage  $sent  the message as it was when sent: its attempt is the send this answer is for
     */
    public function keep(ConversationMessage $sent, SendOutcome $outcome): void
    {
        [$conversationId, $answeredAt] = DB::transaction(function () use ($sent, $outcome): array {
            $message = ConversationMessage::query()->lockForUpdate()->findOrFail($sent->id);

            if ($message->attempt !== $sent->attempt) {
                return [null, null];
            }

            $message->provider_message_id ??= $outcome->providerMessageId;

            if ($message->status === MessageStatus::Pending) {
                $message->status = $outcome->isAccepted() ? MessageStatus::Sent : MessageStatus::Failed;
                $message->failure_cause = $outcome->cause;
            }

            $message->save();

            $answers = $outcome->isAccepted() && ! $message->automatic && $message->status !== MessageStatus::Failed;

            return [$message->conversation_id, $answers ? $message->occurred_at : null];
        });

        if ($conversationId === null) {
            return;
        }

        if ($outcome->recipientWaId !== null) {
            Conversation::query()->whereKey($conversationId)->update(['wa_id' => $outcome->recipientWaId]);
        }

        if ($answeredAt !== null) {
            Conversation::query()->whereKey($conversationId)
                ->where(fn (Builder $query) => $query->whereNull('last_inbound_at')->orWhere('last_inbound_at', '<=', $answeredAt))
                ->update(['awaiting_reply' => false]);
        }
    }
}
