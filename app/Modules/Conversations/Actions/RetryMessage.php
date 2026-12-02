<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Exceptions\CannotSend;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Support\Outbox;
use App\Modules\Conversations\Support\SendRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * «Reintentar»: a failed message of the staff goes out again as the same message (no second bubble), by a person's decision
 * only, moved to when it goes out. One that timed out is never sent again: it may well have arrived. A resume retried is the
 * same resume: it neither counts nor restarts the 72 hours, so a template after which another went out is not sent again. Under the conversation's and the message's locks it turns pending, so of two people
 * retrying at once only one sends; it commits before Meta is asked, outside the locks.
 */
final readonly class RetryMessage
{
    public function __construct(private SendRules $rules, private Outbox $outbox) {}

    /**
     * @return ConversationMessage as it stands: unchanged when there was nothing to retry
     *
     * @throws CannotSend when the rules refuse it; the message keeps its cause then
     */
    public function handle(ConversationMessage $message, int $userId): ConversationMessage
    {
        $retry = DB::transaction(function () use ($message, $userId): ?array {
            $conversation = Conversation::query()->lockForUpdate()->findOrFail($message->conversation_id);
            $locked = ConversationMessage::query()->lockForUpdate()->findOrFail($message->id);

            if (! $locked->retryable() || $this->superseded($locked)) {
                return null;
            }

            $refusal = $this->rules->refusalToRetry($conversation, $locked);

            if ($refusal !== null) {
                throw new CannotSend($refusal);
            }

            $locked->status = MessageStatus::Pending;
            // A new send: its callback id changes, so a late status of the one before is ignored.
            $locked->attempt++;
            $locked->failure_cause = null;
            $locked->provider_message_id = null;
            $locked->sent_by_user_id = $userId;
            // It goes out now: it moves to now, and answers whatever the person wrote before.
            $locked->occurred_at = Carbon::now();
            $locked->save();
            $conversation->last_message_at = $locked->occurred_at;
            $conversation->save();

            return [$conversation, $locked];
        });

        if ($retry === null) {
            return $message->refresh();
        }

        [$conversation, $locked] = $retry;
        Log::info('conversation.message_retried', ['conversation_id' => $conversation->id, 'message_id' => $locked->id]);
        $this->outbox->send($conversation, $locked);

        return $locked->refresh();
    }

    /** A template after which another went out: sending it again would be another resume, without its wait nor its count. */
    private function superseded(ConversationMessage $message): bool
    {
        return $message->type === MessageType::Template && ConversationMessage::query()
            ->where('conversation_id', $message->conversation_id)
            ->where('type', MessageType::Template)
            ->where('occurred_at', '>', $message->occurred_at)
            ->exists();
    }
}
