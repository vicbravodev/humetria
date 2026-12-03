<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Enums\SendKind;
use App\Modules\Conversations\Exceptions\AttachmentRefused;
use App\Modules\Conversations\Exceptions\CannotSend;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Support\AttachmentRules;
use App\Modules\Conversations\Support\Outbox;
use App\Modules\Conversations\Support\SendRules;
use App\Modules\Messaging\Data\ChatMediaFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * A file of the staff to the person, only inside the 24-hour window. It is kept on the private disk of the conversations first
 * (outside the lock: it may be large), then written pending under the conversation's lock, and sent from that disk once it
 * committed, so a retry sends the same file. A refusal leaves no file behind.
 */
final readonly class SendAttachment
{
    public function __construct(private AttachmentRules $attachments, private SendRules $rules, private Outbox $outbox) {}

    /**
     * @param  ChatMediaFile  $file  a local temporary file; the caller deletes it
     *
     * @throws AttachmentRefused by its type or its size
     * @throws CannotSend when the rules refuse it; nothing is written then
     */
    public function handle(Conversation $conversation, ChatMediaFile $file, ?string $caption, int $userId): ConversationMessage
    {
        $file = $this->attachments->check($file);
        $type = match (strstr($file->mime, '/', true)) {
            'image' => MessageType::Image,
            'video' => MessageType::Video,
            'audio' => MessageType::Audio,
            default => MessageType::Document,
        };
        $disk = config()->string('filesystems.conversation_files');
        $path = $conversation->id.'/'.Str::uuid()->toString();
        $this->store($file->path, $disk, $path);

        try {
            [$locked, $message] = DB::transaction(function () use ($conversation, $file, $type, $caption, $disk, $path, $userId): array {
                $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
                $refusal = $this->rules->refusal($locked, SendKind::Attachment);

                if ($refusal !== null) {
                    throw new CannotSend($refusal);
                }

                return [$locked, $this->outbox->pending($locked, [
                    'type' => $type,
                    // WhatsApp shows no caption under an audio.
                    'body' => $type === MessageType::Audio ? null : $caption,
                    'file_disk' => $disk,
                    'file_path' => $path,
                    'file_name' => $file->name,
                    'file_mime' => $file->mime,
                    'file_size' => $file->size,
                ], $userId)];
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }

        Log::info('conversation.file_attached', ['conversation_id' => $locked->id, 'message_id' => $message->id, 'type' => $message->type->value]);
        $this->outbox->send($locked, $message);

        return $message->refresh();
    }

    private function store(string $from, string $disk, string $path): void
    {
        $stream = fopen($from, 'rb');

        try {
            // A write the disk refuses (R2 down) or that breaks must not become a message without its file, nor leave a piece of it.
            $stored = $stream !== false && Storage::disk($disk)->writeStream($path, $stream);
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        } finally {
            if ($stream !== false) {
                fclose($stream);
            }
        }

        if (! $stored) {
            Storage::disk($disk)->delete($path);

            throw new RuntimeException('The file could not be kept on the disk of the conversations.');
        }
    }
}
