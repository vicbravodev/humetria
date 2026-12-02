<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Support;

use App\Modules\Conversations\Actions\ApplyMessageStatus;
use App\Modules\Conversations\Actions\ReceiveMessage;
use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Messaging\Contracts\ChatInbox;
use App\Modules\Messaging\Data\ChatReceipt;
use App\Modules\Messaging\Data\ChatStatus;
use App\Modules\Messaging\Data\ChatTraffic;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\InboundChatMessage;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** The conversations as the inbox of the number: what Messaging offers them, the traffic they add to the pause and the ARCO delete. */
final readonly class ConversationChatInbox implements ChatInbox
{
    public function __construct(private ReceiveMessage $receive, private ApplyMessageStatus $apply) {}

    public function receive(InboundChatMessage $message): ChatReceipt
    {
        return $this->receive->handle($message);
    }

    public function status(ChatStatus $status): bool
    {
        return $this->apply->handle($status);
    }

    /** Sent counts what reached sent or beyond; blocked, the failures Meta pins on the number (spam, ecosystem). */
    public function trafficSince(DateTimeInterface $since): ChatTraffic
    {
        $outbound = fn () => ConversationMessage::query()->where('direction', MessageDirection::Outbound)->where('occurred_at', '>=', $since);

        return new ChatTraffic(
            $outbound()->whereIn('status', [MessageStatus::Sent, MessageStatus::Delivered, MessageStatus::Read])->count(),
            $outbound()->where('status', MessageStatus::Failed)->whereIn('failure_cause', [FailureCause::SpamLimited, FailureCause::EcosystemBlocked])->count(),
        );
    }

    /** The files go with the folder of the conversation; the messages, with it (cascade). Throws when the disk keeps them. */
    public function forget(string $e164): int
    {
        // Locked, as a file download keeps its file only under the same lock: none lands after the folder went.
        return DB::transaction(function () use ($e164): int {
            $conversation = Conversation::query()->where('phone', $e164)->lockForUpdate()->first();

            if ($conversation === null) {
                return 0;
            }

            $messages = $conversation->messages()->count();

            // The disks do not throw: files left behind would outlive the request, so nothing goes and it can be run again.
            if (! Storage::disk(config()->string('filesystems.conversation_files'))->deleteDirectory($conversation->id)) {
                throw new RuntimeException('conversation.forget_files_failed');
            }

            $conversation->delete();

            Log::info('conversation.forgotten', ['conversation_id' => $conversation->id, 'messages' => $messages]);

            return $messages;
        });
    }
}
