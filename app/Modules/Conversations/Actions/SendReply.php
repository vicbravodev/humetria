<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Enums\SendKind;
use App\Modules\Conversations\Exceptions\CannotSend;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Support\Outbox;
use App\Modules\Conversations\Support\SendRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Text of the staff to the person, only inside the 24-hour window: the rules read the conversation under its lock, so a window
 * that closed while the screen was open refuses it with its reason. It commits pending before Meta is asked, outside the lock.
 */
final readonly class SendReply
{
    public function __construct(private SendRules $rules, private Outbox $outbox) {}

    /** @throws CannotSend when the rules refuse it; nothing is written then */
    public function handle(Conversation $conversation, string $body, int $userId): ConversationMessage
    {
        [$locked, $message] = DB::transaction(function () use ($conversation, $body, $userId): array {
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $refusal = $this->rules->refusal($locked, SendKind::Text);

            if ($refusal !== null) {
                throw new CannotSend($refusal);
            }

            return [$locked, $this->outbox->pending($locked, ['type' => MessageType::Text, 'body' => $body], $userId)];
        });

        Log::info('conversation.replied', ['conversation_id' => $locked->id, 'message_id' => $message->id]);
        $this->outbox->send($locked, $message);

        return $message->refresh();
    }
}
