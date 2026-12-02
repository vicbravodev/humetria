<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Modules\Conversations\Enums\SendKind;
use App\Modules\Conversations\Exceptions\CannotSend;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Support\Outbox;
use App\Modules\Conversations\Support\SendRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * «Retomar»: the resume template, once the window closed, 72 hours after the last template and at most twice without an answer.
 * The rules read the conversation under its lock, so two people resuming at once send one; the resume counts from the moment it
 * is written, sent or not (a failed one is retried, not resumed again). It commits before Meta is asked, outside the lock.
 */
final readonly class ResumeConversation
{
    public function __construct(private SendRules $rules, private Outbox $outbox) {}

    /** @throws CannotSend when the rules refuse it; nothing is written then */
    public function handle(Conversation $conversation, int $userId): ConversationMessage
    {
        [$locked, $message] = DB::transaction(function () use ($conversation, $userId): array {
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $refusal = $this->rules->refusal($locked, SendKind::Resume);

            if ($refusal !== null) {
                throw new CannotSend($refusal);
            }

            $locked->unanswered_templates++;

            return [$locked, $this->outbox->pendingTemplate($locked, SendKind::Resume, $userId)];
        });

        Log::info('conversation.resumed', ['conversation_id' => $locked->id, 'message_id' => $message->id, 'resumes' => $locked->unanswered_templates]);
        $this->outbox->sendTemplate($locked, $message);

        return $message->refresh();
    }
}
