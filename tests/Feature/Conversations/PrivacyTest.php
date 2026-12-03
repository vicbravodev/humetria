<?php

declare(strict_types=1);

use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Jobs\DownloadMedia;
use App\Modules\Conversations\Jobs\SendAutoReply;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\ChatMediaFile;
use App\Modules\Messaging\Support\FakeWhatsAppChat;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config(['whatsapp.app_secrets' => [META_SECRET], 'messaging.recipient_keys' => [1 => base64_encode('a-key')]]);
    Http::preventStrayRequests();
    Queue::fake();
    Storage::fake(config()->string('filesystems.conversation_files'));
});

/** @return Closure(): list<string> every log line written from now on, message and context together */
function logLines(): Closure
{
    $lines = [];
    Log::listen(function (MessageLogged $entry) use (&$lines): void {
        $lines[] = $entry->message.' '.json_encode($entry->context, JSON_UNESCAPED_UNICODE);
    });

    return function () use (&$lines): array {
        return $lines;
    };
}

/**
 * @param  array<string, mixed>  $message
 * @return array<string, mixed>
 */
function privacyWebhook(array $message, string $id): array
{
    return ['entry' => [['changes' => [['field' => 'messages', 'value' => ['messages' => [['from' => '5218186875767', 'id' => $id, 'timestamp' => '1795000000', ...$message]]]]]]]];
}

/** @return array<string, int> the rows of every table a message could touch */
function rowCounts(): array
{
    $tables = ['conversations', 'conversation_messages', 'messaging_webhook_events', 'messaging_opt_outs', 'messaging_deliveries', 'audit_entries'];

    return array_combine($tables, array_map(fn (string $table): int => DB::table($table)->count(), $tables));
}

it('leaves the database as it was, and no phone nor text in the logs, for a phone without a conversation', function (): void {
    Conversation::factory()->create(['phone' => '+525512345678']);
    $before = rowCounts();
    $lines = logLines();

    postMeta(privacyWebhook(['type' => 'text', 'text' => ['body' => 'Hola, quiero una demo']], 'wamid.SECRET1'))->assertOk();

    expect(rowCounts())->toBe($before)
        ->and(implode("\n", $lines()))->not->toContain('8186875767')->not->toContain('Hola, quiero')->not->toContain('wamid');
});

it('never logs the phone, the text, the file name nor the wamid of the messages of a conversation', function (): void {
    $conversation = Conversation::factory()->create(['phone' => '+528186875767']);
    $chat = new FakeWhatsAppChat;
    app()->instance(WhatsAppChat::class, $chat);
    $lines = logLines();

    postMeta(privacyWebhook(['type' => 'text', 'text' => ['body' => 'Hola, quiero una demo']], 'wamid.SECRET1'))->assertOk();
    postMeta(privacyWebhook(['type' => 'button', 'button' => ['text' => 'Elegir horario']], 'wamid.SECRET2'))->assertOk();
    postMeta(privacyWebhook(['type' => 'document', 'document' => ['id' => 'media-1', 'mime_type' => 'application/pdf', 'filename' => 'cotizacion-secreta.pdf']], 'wamid.SECRET3'))->assertOk();

    $reply = ConversationMessage::query()->where('direction', MessageDirection::Outbound)->sole();
    app()->call([new SendAutoReply($reply->id), 'handle']);
    $path = (string) tempnam(sys_get_temp_dir(), 'chat-test');
    file_put_contents($path, '%PDF');
    $chat->downloads['media-1'] = new ChatMediaFile($path, 'application/pdf', 'cotizacion-secreta.pdf', 4);
    app()->call([new DownloadMedia(ConversationMessage::query()->where('media_id', 'media-1')->sole()->id), 'handle']);
    postMeta(['entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [['id' => 'wamid.fake-chat-1', 'status' => 'read', 'timestamp' => '1795000100', 'recipient_id' => '5218186875767']]]]]]]])->assertOk();
    postMeta(privacyWebhook(['type' => 'text', 'text' => ['body' => 'STOP']], 'wamid.SECRET4'))->assertOk();

    $logged = implode("\n", $lines());

    expect($reply->refresh()->status)->toBe(MessageStatus::Read)
        ->and($conversation->refresh()->closed_at)->not->toBeNull()
        ->and($logged)->toContain('conversation.message_received')
        ->and($logged)->not->toContain('8186875767')
        ->and($logged)->not->toContain('Hola, quiero')
        ->and($logged)->not->toContain('Elegir horario')
        ->and($logged)->not->toContain('Dinos qué')
        ->and($logged)->not->toContain('cotizacion')
        ->and($logged)->not->toContain('wamid');
});
