<?php

declare(strict_types=1);

use App\Modules\Conversations\Enums\DownloadStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Jobs\DownloadMedia;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Support\ConversationChatInbox;
use App\Modules\Messaging\Contracts\ChatInbox;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\ChatMediaFile;
use App\Modules\Messaging\Support\FakeWhatsAppChat;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

mutates(DownloadMedia::class, ConversationChatInbox::class);

beforeEach(function (): void {
    config(['whatsapp.app_secrets' => [META_SECRET], 'messaging.recipient_keys' => [1 => base64_encode('a-key')]]);
    Http::preventStrayRequests();
    Queue::fake();
    Storage::fake(config()->string('filesystems.conversation_files'));
});

/**
 * @param  array<string, mixed>  $file  what Meta sends under the type: id, mime_type, filename, caption
 * @return array<string, mixed>
 */
function mediaWebhook(string $type, array $file, string $id = 'wamid.IN1'): array
{
    return ['entry' => [['changes' => [['field' => 'messages', 'value' => ['messages' => [['from' => '5218186875767', 'id' => $id, 'timestamp' => '1795000000', 'type' => $type, $type => $file]]]]]]]];
}

/** A file of the person, waiting for its download. */
function pendingFile(): ConversationMessage
{
    return ConversationMessage::factory()->for(Conversation::factory()->create(['phone' => '+528186875767']))->create([
        'type' => MessageType::Document, 'body' => null, 'media_id' => 'media-1', 'file_mime' => 'application/pdf',
        'file_name' => 'cotizacion.pdf', 'download_status' => DownloadStatus::Pending,
    ]);
}

/** A local temporary file, as the chat leaves a download. */
function downloaded(string $contents = '%PDF-1.4 cotización'): ChatMediaFile
{
    $path = (string) tempnam(sys_get_temp_dir(), 'chat-test');
    file_put_contents($path, $contents);

    return new ChatMediaFile($path, 'application/pdf', basename($path), strlen($contents));
}

it('keeps a file the person sent with its caption, mime and name, and queues its download', function (string $type, array $file, ?string $name): void {
    Conversation::factory()->create(['phone' => '+528186875767']);

    postMeta(mediaWebhook($type, $file))->assertOk();

    $message = ConversationMessage::query()->sole();

    expect($message->type)->toBe(MessageType::from($type))
        ->and($message->body)->toBe($file['caption'] ?? null)
        ->and($message->media_id)->toBe('media-1')
        ->and($message->file_mime)->toBe($file['mime_type'])
        ->and($message->file_name)->toBe($name)
        ->and($message->file_path)->toBeNull()
        ->and($message->download_status)->toBe(DownloadStatus::Pending);
    Queue::assertPushed(DownloadMedia::class, fn (DownloadMedia $job): bool => $job->messageId === $message->id
        && $job->afterCommit === true && $job->connection === 'redis-long' && $job->queue === 'conversations');
})->with([
    'document' => ['document', ['id' => 'media-1', 'mime_type' => 'application/pdf', 'filename' => 'cotizacion.pdf', 'caption' => 'La cotización'], 'cotizacion.pdf'],
    'image' => ['image', ['id' => 'media-1', 'mime_type' => 'image/jpeg'], null],
    'audio' => ['audio', ['id' => 'media-1', 'mime_type' => 'audio/ogg'], null],
    'video' => ['video', ['id' => 'media-1', 'mime_type' => 'video/mp4', 'caption' => 'Así se ve'], null],
]);

it('cuts a file name longer than its column', function (): void {
    Conversation::factory()->create(['phone' => '+528186875767']);

    postMeta(mediaWebhook('document', ['id' => 'media-1', 'mime_type' => 'application/pdf', 'filename' => str_repeat('ñ', 300).'.pdf']))->assertOk();

    expect(ConversationMessage::query()->sole()->file_name)->toBe(str_repeat('ñ', 255));
});

it('downloads no sticker', function (): void {
    Conversation::factory()->create(['phone' => '+528186875767']);

    postMeta(mediaWebhook('sticker', ['id' => 'media-1', 'mime_type' => 'image/webp']))->assertOk();

    Queue::assertNotPushed(DownloadMedia::class);
});

it('copies the downloaded file to the private disk of the conversations and deletes the temporary one', function (): void {
    $chat = new FakeWhatsAppChat;
    $chat->downloads['media-1'] = $file = downloaded();
    app()->instance(WhatsAppChat::class, $chat);
    $message = pendingFile();

    app()->call([new DownloadMedia($message->id), 'handle']);

    $message->refresh();
    $disk = config()->string('filesystems.conversation_files');

    expect($message->download_status)->toBe(DownloadStatus::Downloaded)
        ->and($message->file_disk)->toBe($disk)
        ->and($message->file_path)->toBe("{$message->conversation_id}/{$message->id}")
        ->and(Storage::disk($disk)->get("{$message->conversation_id}/{$message->id}"))->toBe('%PDF-1.4 cotización')
        ->and($message->file_size)->toBe(strlen('%PDF-1.4 cotización'))
        ->and($message->file_name)->toBe('cotizacion.pdf')
        ->and($message->file_mime)->toBe('application/pdf')
        ->and(file_exists($file->path))->toBeFalse();
});

it('tries a failed download again after one and five minutes, and then gives the file up', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    $message = pendingFile();

    foreach ([1 => 60, 2 => 300] as $attempt => $delay) {
        $job = (new DownloadMedia($message->id))->withFakeQueueInteractions();
        $job->job->attempts = $attempt;
        app()->call([$job, 'handle']);
        $job->assertReleased($delay);
        expect($message->refresh()->download_status)->toBe(DownloadStatus::Pending);
    }

    $job = (new DownloadMedia($message->id))->withFakeQueueInteractions();
    $job->job->attempts = 3;
    app()->call([$job, 'handle']);

    $job->assertNotReleased();
    expect($message->refresh()->download_status)->toBe(DownloadStatus::Failed)
        ->and($message->file_path)->toBeNull();
});

it('asks for no more than 100 MB of an inbound file', function (): void {
    $chat = Mockery::mock(WhatsAppChat::class);
    $chat->shouldReceive('download')->once()->with('media-1', Mockery::type('string'), 100 * 1024 * 1024)->andReturnNull();
    app()->instance(WhatsAppChat::class, $chat);
    $message = pendingFile();

    $job = (new DownloadMedia($message->id))->withFakeQueueInteractions();
    $job->job->attempts = 3;
    app()->call([$job, 'handle']);

    expect($message->refresh()->download_status)->toBe(DownloadStatus::Failed);
});

it('downloads a file once, and never one that is gone', function (): void {
    $chat = Mockery::mock(WhatsAppChat::class);
    $chat->shouldNotReceive('download');
    app()->instance(WhatsAppChat::class, $chat);
    $message = pendingFile();
    $message->update(['download_status' => DownloadStatus::Downloaded]);

    app()->call([new DownloadMedia($message->id), 'handle']);
    app()->call([new DownloadMedia('2b0f1c9e-4c8d-4a5e-9f3a-1d2e3f4a5b6c'), 'handle']);

    expect($message->refresh()->download_status)->toBe(DownloadStatus::Downloaded);
});

it('gives a file up when its last attempt failed for any other reason, but never one already on the disk', function (): void {
    $waiting = pendingFile();
    $kept = ConversationMessage::factory()->for($waiting->conversation)->create(['media_id' => 'media-2', 'download_status' => DownloadStatus::Downloaded]);

    (new DownloadMedia($waiting->id))->failed();
    (new DownloadMedia($kept->id))->failed();
    (new DownloadMedia('2b0f1c9e-4c8d-4a5e-9f3a-1d2e3f4a5b6c'))->failed();

    expect($waiting->refresh()->download_status)->toBe(DownloadStatus::Failed)
        ->and($kept->refresh()->download_status)->toBe(DownloadStatus::Downloaded);
});

it('tries again when the disk does not take the file, and never says it was kept', function (): void {
    $chat = new FakeWhatsAppChat;
    $chat->downloads['media-1'] = $file = downloaded();
    app()->instance(WhatsAppChat::class, $chat);
    $message = pendingFile();
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('writeStream')->once()->andReturnFalse();
    Storage::shouldReceive('disk')->with(config()->string('filesystems.conversation_files'))->andReturn($disk);

    $job = (new DownloadMedia($message->id))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    $job->assertReleased(60);
    expect($message->refresh()->download_status)->toBe(DownloadStatus::Pending)
        ->and($message->file_path)->toBeNull()
        ->and(file_exists($file->path))->toBeFalse();
});

it('leaves no file behind when the conversation is forgotten while its file downloads', function (): void {
    $message = pendingFile();
    $file = downloaded();
    $chat = Mockery::mock(WhatsAppChat::class);
    $chat->shouldReceive('download')->once()->andReturnUsing(function () use ($message, $file): ChatMediaFile {
        app(ChatInbox::class)->forget('+528186875767');

        return $file;
    });
    app()->instance(WhatsAppChat::class, $chat);

    app()->call([new DownloadMedia($message->id), 'handle']);

    expect(Storage::disk(config()->string('filesystems.conversation_files'))->allFiles())->toBe([])
        ->and(ConversationMessage::query()->count())->toBe(0)
        ->and(file_exists($file->path))->toBeFalse();
});

it('ends a download before its supervisor kills it, and after the download itself times out', function (): void {
    $timeout = (new DownloadMedia('2b0f1c9e-4c8d-4a5e-9f3a-1d2e3f4a5b6c'))->timeout;

    expect($timeout)->toBeLessThan(config()->integer('horizon.defaults.supervisor-conversations.timeout'))
        ->and($timeout)->toBeGreaterThan(config()->integer('whatsapp.download_timeout_seconds') + config()->integer('whatsapp.timeout_seconds'));
});
