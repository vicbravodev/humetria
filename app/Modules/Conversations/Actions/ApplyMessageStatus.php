<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Messaging\Data\ChatStatus;
use App\Modules\Messaging\Data\FailureCause;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * A status of Meta for a message of a conversation, found by Meta's id or by the id of ours it carried back (it may arrive before
 * the send kept Meta's). It only moves forward (pending, sent, delivered, read), and failed only before delivered. Idempotent:
 * Messaging may offer it again, and a repeat or a late status still answers that the message is ours.
 */
final class ApplyMessageStatus
{
    private const array ORDER = ['pending', 'sent', 'delivered', 'read'];

    public function handle(ChatStatus $status): bool
    {
        $message = $this->find($status);

        if ($message === null) {
            return false;
        }

        $message->provider_message_id ??= $status->providerMessageId;
        $new = MessageStatus::tryFrom($status->status);

        if ($new !== null && $this->advances($message->status, $new)) {
            $message->status = $new;
            $message->failure_cause = $new === MessageStatus::Failed ? FailureCause::tryFrom($status->failureCause ?? '') : null;
            Log::info('conversation.message_status_changed', ['message_id' => $message->id, 'status' => $new->value]);
        }

        $message->save();

        return true;
    }

    private function find(ChatStatus $status): ?ConversationMessage
    {
        $byId = ConversationMessage::query()->where('provider_message_id', $status->providerMessageId)->lockForUpdate()->first();

        if ($byId !== null || $status->callbackId === null || ! Str::isUuid($status->callbackId)) {
            return $byId;
        }

        return ConversationMessage::query()->whereKey($status->callbackId)->lockForUpdate()->first();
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
