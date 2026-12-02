<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Jobs;

use App\Modules\Conversations\Enums\DownloadStatus;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Brings a file the person sent from Meta to the private disk of the conversations, at `{conversation}/{message}` (no name of the
 * person's in the path), streamed both ways: up to 100 MB. Only its message travels. A failed download is tried again after one
 * and five minutes; after the third the file is given up (failed), without an exception that would carry anything.
 */
final class DownloadMedia implements ShouldQueue
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Seconds: past the download's own timeout, below its supervisor's 300, so the job ends and cleans up before it is killed. */
    public int $timeout = 240;

    /** @var list<int> seconds before the second and the third attempt */
    public array $backoff = [60, 300];

    public function __construct(public readonly string $messageId)
    {
        $this->onConnection('redis-long')->onQueue('conversations');
    }

    public function handle(WhatsAppChat $chat): void
    {
        $message = ConversationMessage::query()->find($this->messageId);

        if ($message?->media_id === null || $message->download_status !== DownloadStatus::Pending) {
            return;
        }

        $temporary = sys_get_temp_dir().'/conversation-file-'.Str::uuid()->toString();
        $file = $chat->download($message->media_id, $temporary, config()->integer('conversations.inbound_max_bytes'));

        try {
            $file === null ? $this->retryOrGiveUp($message) : $this->keep($message, $file->path, $file->size);
        } finally {
            foreach ([$temporary, $file === null ? $temporary : $file->path] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    /** The disk failed on the last attempt (or the worker gave up on it): the file must not stay waiting. */
    public function failed(): void
    {
        $message = ConversationMessage::query()->find($this->messageId);

        if ($message?->download_status === DownloadStatus::Pending) {
            $this->giveUp($message);
        }
    }

    private function keep(ConversationMessage $message, string $from, int $size): void
    {
        $disk = config()->string('filesystems.conversation_files');
        $path = "{$message->conversation_id}/{$message->id}";
        $stream = fopen($from, 'rb');

        try {
            // The disks do not throw: a write they refuse (R2 down) is a failed attempt, never a file said to be kept.
            $written = $stream !== false && Storage::disk($disk)->writeStream($path, $stream);
        } finally {
            if ($stream !== false) {
                fclose($stream);
            }
        }

        if (! $written) {
            $this->retryOrGiveUp($message);

            return;
        }

        // Under the lock forget() takes too: a conversation forgotten while the file was on its way takes the file with it.
        $kept = DB::transaction(function () use ($message, $disk, $path, $size): bool {
            if (Conversation::query()->lockForUpdate()->find($message->conversation_id) === null) {
                return false;
            }

            return $message->update(['file_disk' => $disk, 'file_path' => $path, 'file_size' => $size, 'download_status' => DownloadStatus::Downloaded]);
        });

        if (! $kept) {
            Storage::disk($disk)->delete($path);

            return;
        }

        Log::info('conversation.file_downloaded', ['conversation_id' => $message->conversation_id, 'message_id' => $message->id]);
    }

    private function retryOrGiveUp(ConversationMessage $message): void
    {
        if ($this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1]);

            return;
        }

        $this->giveUp($message);
    }

    private function giveUp(ConversationMessage $message): void
    {
        $message->update(['download_status' => DownloadStatus::Failed]);
        Log::warning('conversation.file_download_failed', ['conversation_id' => $message->conversation_id, 'message_id' => $message->id]);
    }
}
