<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Actions\RecordAudit;
use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\SendKind;
use App\Modules\Conversations\Exceptions\CannotSend;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Support\Outbox;
use App\Modules\Conversations\Support\SendRules;
use App\Modules\Demos\Contracts\DemoLeads;
use App\Modules\Demos\Data\DemoLead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * «Escribir por WhatsApp» on a demo request: one conversation per phone, now showing this request. The first template goes out
 * only when nothing went out before but definite failures (a pending one, or one whose outcome is uncertain, counts as sent), so two people starting at once send one. The
 * conversation and its pending template commit before Meta is asked, and Meta is asked outside the lock.
 */
final readonly class StartConversation
{
    public function __construct(
        private DemoLeads $leads,
        private SendRules $rules,
        private Outbox $outbox,
        private RecordAudit $recordAudit,
    ) {}

    /** @throws CannotSend when the first template would go out and the rules refuse it; nothing is written then */
    public function handle(string $demoRequestId, int $userId): Conversation
    {
        $lead = $this->leads->find($demoRequestId) ?? throw new ModelNotFoundException;

        [$conversation, $message, $relinked] = DB::transaction(fn (): array => $this->open($lead, $userId));

        if ($relinked) {
            Log::info('conversation.relinked', ['conversation_id' => $conversation->id, 'demo_request_id' => $lead->id]);
        }

        if ($message !== null) {
            $this->outbox->sendTemplate($conversation, $message);
        }

        return $conversation->refresh();
    }

    /** @return array{Conversation, ConversationMessage|null, bool} the conversation, its first template when it must go out, and whether it now shows another request */
    private function open(DemoLead $lead, int $userId): array
    {
        $now = Carbon::now();

        // Of two people starting at once, one inserts and the other waits for it, then finds its row.
        Conversation::query()->insertOrIgnore([
            'id' => Str::uuid()->toString(),
            'demo_request_id' => $lead->id,
            'contact_name' => $lead->contactName,
            'company' => $lead->company,
            'phone' => $lead->whatsapp,
            'last_message_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $conversation = Conversation::query()->where('phone', $lead->whatsapp)->lockForUpdate()->firstOrFail();
        $conversation->demo_request_id = $lead->id;
        $conversation->contact_name = $lead->contactName;
        $conversation->company = $lead->company;

        $relinked = $conversation->isDirty('demo_request_id');
        $conversation->save();

        if ($this->sentBefore($conversation)) {
            return [$conversation, null, $relinked];
        }

        $refusal = $this->rules->refusal($conversation, SendKind::Start);

        if ($refusal !== null) {
            throw new CannotSend($refusal);
        }

        $message = $this->outbox->pendingTemplate($conversation, SendKind::Start, $userId);

        Log::info('conversation.started', ['conversation_id' => $conversation->id, 'demo_request_id' => $lead->id, 'message_id' => $message->id]);
        $this->recordAudit->handle('conversation.started', $conversation, ['demo_request_id' => $lead->id]);

        return [$conversation, $message, $relinked];
    }

    /** Something went out, or may have: anything but a definite failure (a pending send, or an uncertain failure, counts). */
    private function sentBefore(Conversation $conversation): bool
    {
        return $conversation->messages()
            ->where('direction', MessageDirection::Outbound)
            ->where(fn (Builder $query) => $query->where('status', '!=', MessageStatus::Failed)->orWhereIn('failure_cause', ConversationMessage::UNCERTAIN_CAUSES))
            ->exists();
    }
}
