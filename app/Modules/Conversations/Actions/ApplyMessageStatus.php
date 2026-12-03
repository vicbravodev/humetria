<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Messaging\Data\ChatStatus;
use App\Modules\Messaging\Data\FailureCause;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * A status of Meta for a message of a conversation, found by Meta's id or by the id of ours it carried back (it may arrive before
 * the send kept Meta's). It only moves forward (pending, sent, delivered, read), and failed only before delivered. Idempotent:
 * Messaging may offer it again, and a repeat or a late status still answers that the message is ours. A reply of the staff that
 * Meta fails after taking it answered nobody: the conversation awaits a reply again, unless another reply since still stands.
 */
final class ApplyMessageStatus
{
    private const array ORDER = ['pending', 'sent', 'delivered', 'read'];

    public function handle(ChatStatus $status): bool
    {
        [$callbackId, $attempt] = $this->attemptOf($status->callbackId);

        // A failure may touch the conversation: its lock comes first, as everywhere in the module (conversation, then message).
        $conversation = $status->status === MessageStatus::Failed->value ? $this->conversationOf($status, $callbackId) : null;
        $message = $this->find($status, $callbackId);

        if ($message === null) {
            return false;
        }

        // A status of an earlier send of a retried message: ours, so not an orphan, and nothing to change.
        if ($callbackId === $message->id && $attempt < $message->attempt) {
            return true;
        }

        $message->provider_message_id ??= $status->providerMessageId;
        $new = MessageStatus::tryFrom($status->status);

        if ($new !== null && $this->advances($message->status, $new)) {
            $message->status = $new;
            $message->failure_cause = $new === MessageStatus::Failed ? FailureCause::tryFrom($status->failureCause ?? '') : null;
            Log::info('conversation.message_status_changed', ['message_id' => $message->id, 'status' => $new->value]);
        }

        $message->save();

        if ($conversation !== null && $message->status === MessageStatus::Failed && $message->direction === MessageDirection::Outbound && ! $message->automatic) {
            $this->awaitAgain($conversation);
        }

        return true;
    }

    private function find(ChatStatus $status, ?string $callbackId): ?ConversationMessage
    {
        $byId = ConversationMessage::query()->where('provider_message_id', $status->providerMessageId)->lockForUpdate()->first();

        if ($byId !== null || $callbackId === null) {
            return $byId;
        }

        return ConversationMessage::query()->whereKey($callbackId)->lockForUpdate()->first();
    }

    /** The conversation of the message the status names, locked; null when the message is not ours. */
    private function conversationOf(ChatStatus $status, ?string $callbackId): ?Conversation
    {
        $id = ConversationMessage::query()->where('provider_message_id', $status->providerMessageId)->value('conversation_id')
            ?? ($callbackId === null ? null : ConversationMessage::query()->whereKey($callbackId)->value('conversation_id'));

        return is_string($id) ? Conversation::query()->lockForUpdate()->find($id) : null;
    }

    /** Open, written to and without a reply of the staff since that still stands: the person waits again. */
    private function awaitAgain(Conversation $conversation): void
    {
        if ($conversation->closed_at !== null || $conversation->last_inbound_at === null || $conversation->awaiting_reply) {
            return;
        }

        $answered = $conversation->messages()
            ->where('direction', MessageDirection::Outbound)
            ->where('automatic', false)
            ->where('status', '!=', MessageStatus::Failed)
            ->where('occurred_at', '>=', $conversation->last_inbound_at)
            ->exists();

        if (! $answered) {
            $conversation->awaiting_reply = true;
            $conversation->save();
        }
    }

    /**
     * The message and the send a callback id names (ConversationMessage::callbackId): `{id}` is the first send, `{id}:{n}` the n-th.
     *
     * @return array{string|null, int}
     */
    private function attemptOf(?string $callbackId): array
    {
        $parts = explode(':', $callbackId ?? '');
        $attempt = count($parts) === 2 && ctype_digit($parts[1]) ? (int) $parts[1] : (count($parts) === 1 ? 1 : 0);

        return Str::isUuid($parts[0]) && $attempt > 0 ? [$parts[0], $attempt] : [null, 0];
    }

    private function advances(MessageStatus $current, MessageStatus $new): bool
    {
        if ($current === MessageStatus::Failed) {
            return false;
        }

        if ($new === MessageStatus::Failed) {
            return in_array($current, [MessageStatus::Pending, MessageStatus::Sent], true);
        }

        return array_search($new->value, self::ORDER, true) > array_search($current->value, self::ORDER, true);
    }
}
