<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Modules\Conversations\Enums\DownloadStatus;
use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Jobs\DownloadMedia;
use App\Modules\Conversations\Jobs\SendAutoReply;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Messaging\Data\ChatReceipt;
use App\Modules\Messaging\Data\InboundChatMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * A message the person wrote to the number, inside the webhook's transaction. Only a phone with a conversation is ours (by its
 * number, or by the id Meta answers with outside Mexico); any other leaves no row and no log. The conversation is locked, so a
 * message Meta delivers twice at once is still kept, and counted unread, once.
 */
final class ReceiveMessage
{
    /** Meta's types kept as they come; anything else (sticker, location, contacts…) is kept as unsupported. */
    private const array TYPES = ['text', 'button', 'image', 'document', 'audio', 'video'];

    /** The types whose file is downloaded to our disk. */
    private const array FILES = [MessageType::Image, MessageType::Document, MessageType::Audio, MessageType::Video];

    /** The length of the file_name column. */
    private const int NAME_LENGTH = 255;

    /** The buttons of the first template that get an answer by themselves, and that answer. */
    private const array AUTO_REPLIES = [
        'Elegir horario' => 'Dinos qué día y hora te acomodan.',
        'Prefiero una llamada' => '¿A qué hora te llamamos?',
    ];

    public function __construct(private readonly NotifyTeam $notifyTeam) {}

    public function handle(InboundChatMessage $message): ChatReceipt
    {
        $conversation = Conversation::query()
            ->where('phone', $message->phone)
            ->orWhere('wa_id', substr($message->phone, 1))
            ->lockForUpdate()
            ->first();

        if ($conversation === null) {
            return ChatReceipt::NotMine;
        }

        if (ConversationMessage::query()->where('provider_message_id', $message->providerMessageId)->exists()) {
            return ChatReceipt::Duplicate;
        }

        // Meta's clock, but never after ours: a message dated ahead would hold the 24-hour window open past its end.
        $occurredAt = Carbon::createFromTimestampUTC($message->timestamp)->min(Carbon::now());
        $type = in_array($message->type, self::TYPES, true) ? MessageType::from($message->type) : MessageType::Unsupported;

        $stored = $conversation->messages()->create([
            'direction' => MessageDirection::Inbound,
            'type' => $type,
            'body' => $type === MessageType::Unsupported ? null : $message->text,
            'provider_message_id' => $message->providerMessageId,
            'status' => MessageStatus::Delivered,
            'occurred_at' => $occurredAt,
            ...$this->file($type, $message),
        ]);

        if ($stored->download_status === DownloadStatus::Pending) {
            DownloadMedia::dispatch($stored->id)->afterCommit();
        }

        $this->touch($conversation, $message, $occurredAt);
        $this->notifyTeam->handle($conversation);

        // A closed conversation (the person said STOP, now or before) gets nothing by itself.
        if ($type === MessageType::Button && $conversation->closed_at === null) {
            $this->autoReply($conversation, $message->text);
        }

        Log::info('conversation.message_received', ['conversation_id' => $conversation->id, 'message_id' => $stored->id, 'type' => $type->value]);

        return ChatReceipt::Stored;
    }

    /** @return array<model-property<ConversationMessage>, mixed> the file columns of a message that brings one, waiting for its download */
    private function file(MessageType $type, InboundChatMessage $message): array
    {
        if (! in_array($type, self::FILES, true) || $message->mediaId === null) {
            return [];
        }

        return [
            'media_id' => $message->mediaId,
            'file_mime' => $message->mime,
            'file_name' => $message->fileName === null ? null : mb_substr($message->fileName, 0, self::NAME_LENGTH),
            'download_status' => DownloadStatus::Pending,
        ];
    }

    /** Pending until its job sends it; it leaves the conversation awaiting the staff's reply. */
    private function autoReply(Conversation $conversation, ?string $label): void
    {
        $reply = self::AUTO_REPLIES[$label ?? ''] ?? null;

        if ($reply === null) {
            return;
        }

        $automatic = $conversation->messages()->create([
            'direction' => MessageDirection::Outbound,
            'type' => MessageType::Text,
            'body' => $reply,
            'status' => MessageStatus::Pending,
            'automatic' => true,
            'occurred_at' => Carbon::now(),
        ]);

        SendAutoReply::dispatch($automatic->id)->afterCommit();
    }

    private function touch(Conversation $conversation, InboundChatMessage $message, Carbon $occurredAt): void
    {
        $conversation->unread_count++;
        $conversation->unanswered_templates = 0;

        // Webhooks may arrive out of order: the window counts from the person's latest message, never from an older one.
        if ($conversation->last_inbound_at === null || $occurredAt->isAfter($conversation->last_inbound_at)) {
            $conversation->last_inbound_at = $occurredAt;
        }

        if ($occurredAt->isAfter($conversation->last_message_at)) {
            $conversation->last_message_at = $occurredAt;
        }

        if ($message->isStop && $conversation->closed_at === null) {
            $conversation->closed_at = Carbon::now();
            Log::info('conversation.closed', ['conversation_id' => $conversation->id]);
        } elseif ($message->isStart && $conversation->closed_at !== null) {
            $conversation->closed_at = null;
            Log::info('conversation.reopened', ['conversation_id' => $conversation->id]);
        }

        // A closed conversation cannot be answered: a STOP, or anything written after it, awaits no reply.
        $conversation->awaiting_reply = $conversation->closed_at === null;
        $conversation->save();
    }
}
