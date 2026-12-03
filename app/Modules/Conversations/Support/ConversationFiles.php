<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Support;

use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The file of a message, to whoever attends the conversations. Its type and name came from the person's phone, so neither is
 * trusted: the type leaves only when it is one of this list (anything else is bytes to save), it is never sniffed into another,
 * and only a raster image, an audio or a video is shown in the page; the rest is a file to keep. Never kept by a browser or proxy.
 */
final readonly class ConversationFiles
{
    /** The types served as themselves: what WhatsApp carries and the console sends. */
    private const array TYPES = [
        'image/jpeg', 'image/png', 'image/webp',
        'audio/aac', 'audio/amr', 'audio/mpeg', 'audio/mp4', 'audio/ogg',
        'video/mp4', 'video/3gpp',
        'application/pdf', 'text/plain', 'application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-powerpoint',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    /** The kinds the page shows itself, in an image, an audio or a video of its own origin. */
    private const array SHOWN = ['image', 'audio', 'video'];

    /** Nothing inside a file opened on its own runs or loads anything (SecurityHeaders keeps a policy the response has). */
    private const string POLICY = "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'";

    /** A 404 when the message has no file on the disk (not downloaded yet, failed, or a message without one). */
    public function stream(ConversationMessage $message): StreamedResponse
    {
        $disk = Storage::disk($message->file_disk ?? config()->string('filesystems.conversation_files'));
        abort_if($message->file_path === null || ! $disk->exists($message->file_path), 404);

        // Its parameters (`; codecs=opus`) and its case are Meta's; only the bare type is looked up.
        $type = strtolower(trim(strstr($message->file_mime ?? '', ';', true) ?: ($message->file_mime ?? '')));
        $type = in_array($type, self::TYPES, true) ? $type : 'application/octet-stream';
        $shown = in_array(strstr($type, '/', true), self::SHOWN, true);

        $name = $this->name($message->file_name);

        return $disk->response($message->file_path, null, [
            'Content-Type' => $type,
            'Content-Disposition' => HeaderUtils::makeDisposition($shown ? 'inline' : 'attachment', $name, $this->fallback($name)),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => self::POLICY,
        ]);
    }

    /**
     * Deletes the folder of a conversation on every disk its messages keep files on, and on the configured one. False when a
     * disk refused, or is no longer configured: then the conversation stays, so no file outlives it.
     */
    public function deleteFolder(Conversation $conversation): bool
    {
        $disks = $conversation->messages()->whereNotNull('file_disk')->distinct()->pluck('file_disk')
            ->push(config()->string('filesystems.conversation_files'))->unique();

        return $disks->every(fn (string $disk): bool => config("filesystems.disks.{$disk}") !== null
            && Storage::disk($disk)->deleteDirectory($conversation->id));
    }

    /** The name for a browser that reads only ASCII: transliterated, without `%`, and «archivo» when nothing of it is left. */
    private function fallback(string $name): string
    {
        $ascii = trim((string) preg_replace('/[^\x20-\x7E]|%/', '', Str::ascii($name)));

        return $ascii === '' ? 'archivo' : $ascii;
    }

    /** The name without what could break the header or point elsewhere: control characters, quotes and slashes. */
    private function name(?string $name): string
    {
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F"\\\\\/]+/u', '', $name ?? ''));

        return $clean === '' ? 'archivo' : $clean;
    }
}
