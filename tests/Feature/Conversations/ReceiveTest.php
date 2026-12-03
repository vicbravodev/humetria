<?php

declare(strict_types=1);

use App\Modules\Conversations\Actions\ApplyMessageStatus;
use App\Modules\Conversations\Actions\ReceiveMessage;
use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Jobs\SendAutoReply;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Providers\ConversationsServiceProvider;
use App\Modules\Conversations\Support\ConversationChatInbox;
use App\Modules\Messaging\Contracts\ChatInbox;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\ChatReceipt;
use App\Modules\Messaging\Data\ChatStatus;
use App\Modules\Messaging\Data\ChatTraffic;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\InboundChatMessage;
use App\Modules\Messaging\Data\SendOutcome;
use App\Modules\Messaging\Models\WebhookEvent;
use App\Modules\Messaging\Support\FakeWhatsAppChat;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

mutates(ApplyMessageStatus::class, ReceiveMessage::class, ConversationChatInbox::class, ConversationsServiceProvider::class, SendAutoReply::class);

beforeEach(function (): void {
    config(['whatsapp.app_secrets' => [META_SECRET], 'messaging.recipient_keys' => [1 => base64_encode('a-key')]]);
    Http::preventStrayRequests();
    Queue::fake();
});

/**
 * One message as Meta signs it, from a Mexican mobile written the way Meta writes it (521…).
 *
 * @param  array<string, mixed>  $message  what Meta sends in one `messages[]` element, besides from, id and timestamp
 * @return array<string, mixed>
 */
function inboxWebhook(array $message, string $id = 'wamid.IN1', string $from = '5218186875767', string $timestamp = '1795000000'): array
{
    return ['entry' => [['changes' => [['field' => 'messages', 'value' => ['messages' => [['from' => $from, 'id' => $id, 'timestamp' => $timestamp, ...$message]]]]]]]];
}

/** @return array<string, mixed> */
function inboxText(string $text, string $id = 'wamid.IN1', string $timestamp = '1795000000'): array
{
    return inboxWebhook(['type' => 'text', 'text' => ['body' => $text]], $id, timestamp: $timestamp);
}

function prospect(array $attributes = []): Conversation
{
    return Conversation::factory()->create(['phone' => '+528186875767', ...$attributes]);
}

it('binds the conversations as the inbox of the number, over the null one of Messaging', function (): void {
    expect(app(ChatInbox::class))->toBeInstanceOf(ConversationChatInbox::class);
});

it('keeps a text the person wrote, through the signed webhook, as unread and awaiting a reply', function (): void {
    $conversation = prospect(['unread_count' => 2, 'awaiting_reply' => false, 'unanswered_templates' => 2, 'last_message_at' => Carbon::parse('2026-11-01', 'UTC')]);

    postMeta(inboxText('Hola, ¿qué días tienen?'))->assertOk();

    $message = ConversationMessage::query()->sole();
    $conversation->refresh();
    $at = Carbon::createFromTimestampUTC(1_795_000_000);

    expect($message->conversation_id)->toBe($conversation->id)
        ->and($message->direction)->toBe(MessageDirection::Inbound)
        ->and($message->type)->toBe(MessageType::Text)
        ->and($message->body)->toBe('Hola, ¿qué días tienen?')
        ->and($message->provider_message_id)->toBe('wamid.IN1')
        ->and($message->status)->toBe(MessageStatus::Delivered)
        ->and($message->automatic)->toBeFalse()
        ->and($message->media_id)->toBeNull()
        ->and($message->download_status)->toBeNull()
        ->and($message->occurred_at->equalTo($at))->toBeTrue()
        ->and($conversation->unread_count)->toBe(3)
        ->and($conversation->awaiting_reply)->toBeTrue()
        ->and($conversation->unanswered_templates)->toBe(0)
        ->and($conversation->last_inbound_at?->equalTo($at))->toBeTrue()
        ->and($conversation->last_message_at->equalTo($at))->toBeTrue();
});

it('recognizes the person by the id Meta answers with when it is not the number', function (): void {
    $conversation = Conversation::factory()->create(['phone' => '+541123456789', 'wa_id' => '5491123456789']);

    postMeta(inboxText('Hola'))->assertOk();
    postMeta(inboxWebhook(['type' => 'text', 'text' => ['body' => 'Hola']], 'wamid.IN2', '5491123456789'))->assertOk();

    expect(ConversationMessage::query()->pluck('conversation_id')->all())->toBe([$conversation->id]);
});

it('answers NotMine and writes nothing for a phone without a conversation', function (): void {
    prospect(['phone' => '+525512345678']);
    $message = new InboundChatMessage('wamid.IN1', '+528186875767', 'text', 'Hola', null, null, null, 1_795_000_000, false, false);

    expect(app(ReceiveMessage::class)->handle($message))->toBe(ChatReceipt::NotMine)
        ->and(ConversationMessage::query()->count())->toBe(0);
});

it('keeps a message Meta delivers twice once, and counts it unread once', function (): void {
    $conversation = prospect();
    $message = new InboundChatMessage('wamid.IN1', '+528186875767', 'text', 'Hola', null, null, null, 1_795_000_000, false, false);

    $first = app(ReceiveMessage::class)->handle($message);
    postMeta(inboxText('Hola'))->assertOk();

    expect($first)->toBe(ChatReceipt::Stored)
        ->and(app(ReceiveMessage::class)->handle($message))->toBe(ChatReceipt::Duplicate)
        ->and(ConversationMessage::query()->count())->toBe(1)
        ->and($conversation->refresh()->unread_count)->toBe(1);
});

it('keeps a sticker, a location and a contact as an unsupported message, with no file', function (string $type, array $body): void {
    prospect();

    postMeta(inboxWebhook(['type' => $type, $type => $body]))->assertOk();

    $message = ConversationMessage::query()->sole();

    expect($message->type)->toBe(MessageType::Unsupported)
        ->and($message->body)->toBeNull()
        ->and($message->media_id)->toBeNull()
        ->and($message->file_mime)->toBeNull()
        ->and($message->download_status)->toBeNull();
})->with([
    'sticker' => ['sticker', ['id' => 'media-1', 'mime_type' => 'image/webp']],
    'location' => ['location', ['latitude' => 25.6, 'longitude' => -100.3]],
    'contacts' => ['contacts', ['name' => ['formatted_name' => 'Ana']]],
]);

it('closes the conversation on a STOP and reopens it on an ALTA', function (): void {
    $conversation = prospect();

    postMeta(inboxText('STOP'))->assertOk();
    $closed = $conversation->refresh()->replicate();
    postMeta(inboxText('ALTA', 'wamid.IN2'))->assertOk();

    expect($closed->closed_at)->not->toBeNull()
        ->and($closed->awaiting_reply)->toBeFalse()
        ->and($conversation->refresh()->closed_at)->toBeNull()
        ->and($conversation->awaiting_reply)->toBeTrue()
        ->and(ConversationMessage::query()->count())->toBe(2);
});

it('never moves the last message of the person back when an older one arrives late', function (): void {
    $conversation = prospect(['last_message_at' => Carbon::createFromTimestampUTC(1_790_000_000)]);

    postMeta(inboxText('Segundo', 'wamid.IN2', '1795000600'))->assertOk();
    postMeta(inboxText('Primero', 'wamid.IN1', '1795000000'))->assertOk();
    $conversation->refresh();

    expect($conversation->last_inbound_at?->getTimestamp())->toBe(1_795_000_600)
        ->and($conversation->last_message_at->getTimestamp())->toBe(1_795_000_600)
        ->and($conversation->unread_count)->toBe(2);
});

it('never dates a message, nor the window it opens, after now', function (): void {
    $this->travelTo(Carbon::createFromTimestampUTC(1_795_000_000));
    $conversation = prospect();

    postMeta(inboxText('Del futuro', 'wamid.IN1', '1795003600'))->assertOk();
    $conversation->refresh();

    expect(ConversationMessage::query()->sole()->occurred_at->getTimestamp())->toBe(1_795_000_000)
        ->and($conversation->last_inbound_at?->getTimestamp())->toBe(1_795_000_000)
        ->and($conversation->last_message_at->getTimestamp())->toBe(1_795_000_000);
});

it('counts as sent every message Meta took in the window, blocked ones too, and those Meta blocked, for the automatic pause', function (): void {
    $since = Carbon::parse('2026-12-02 12:00:00', 'UTC');
    $out = fn (MessageStatus $status, Carbon $at, ?string $wamid, ?FailureCause $cause = null) => ConversationMessage::factory()->create(['direction' => MessageDirection::Outbound, 'status' => $status, 'occurred_at' => $at, 'provider_message_id' => $wamid, 'failure_cause' => $cause]);
    $in = $since->copy()->addMinute();

    $out(MessageStatus::Sent, $since, 'wamid.1');
    $out(MessageStatus::Delivered, $in, 'wamid.2');
    $out(MessageStatus::Read, $in, 'wamid.3');
    $out(MessageStatus::Failed, $in, 'wamid.4', FailureCause::SpamLimited);
    $out(MessageStatus::Pending, $in, null);
    $out(MessageStatus::Failed, $in, null, FailureCause::EcosystemBlocked);
    $out(MessageStatus::Failed, $in, null, FailureCause::OutsideWindow);
    $out(MessageStatus::Sent, $since->copy()->subSecond(), 'wamid.5');
    $out(MessageStatus::Failed, $since->copy()->subSecond(), 'wamid.6', FailureCause::SpamLimited);
    ConversationMessage::factory()->create(['direction' => MessageDirection::Inbound, 'status' => MessageStatus::Delivered, 'occurred_at' => $since]);

    expect(app(ChatInbox::class)->trafficSince($since))->toEqual(new ChatTraffic(4, 2));
});

it('forgets the conversation of a phone, its messages and files, and says how many messages went', function (): void {
    Storage::fake(config()->string('filesystems.conversation_files'));
    $conversation = prospect();
    $other = prospect(['phone' => '+525512345678']);
    ConversationMessage::factory()->count(3)->for($conversation)->create();
    ConversationMessage::factory()->for($other)->create();
    $disk = Storage::disk(config()->string('filesystems.conversation_files'));
    $disk->put("{$conversation->id}/a", 'x');
    $disk->put("{$other->id}/b", 'y');

    expect(app(ChatInbox::class)->forget('+528186875767'))->toBe(3)
        ->and(Conversation::query()->pluck('id')->all())->toBe([$other->id])
        ->and(ConversationMessage::query()->count())->toBe(1)
        ->and($disk->exists("{$conversation->id}/a"))->toBeFalse()
        ->and($disk->exists("{$other->id}/b"))->toBeTrue()
        ->and(app(ChatInbox::class)->forget('+529999999999'))->toBe(0);
});

it('forgets nothing when the disk does not delete the files, so the request can be run again', function (): void {
    $conversation = prospect();
    ConversationMessage::factory()->for($conversation)->create();
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('deleteDirectory')->once()->with($conversation->id)->andReturnFalse();
    Storage::shouldReceive('disk')->with(config()->string('filesystems.conversation_files'))->andReturn($disk);

    expect(fn () => app(ChatInbox::class)->forget('+528186875767'))->toThrow(RuntimeException::class)
        ->and(Conversation::query()->count())->toBe(1)
        ->and(ConversationMessage::query()->count())->toBe(1);
});

it('answers a tap on a button of the first template by itself, once even if Meta delivers it twice', function (string $label, string $reply): void {
    $conversation = prospect();

    postMeta(inboxWebhook(['type' => 'button', 'button' => ['payload' => $label, 'text' => $label]]))->assertOk();
    postMeta(inboxWebhook(['type' => 'button', 'button' => ['payload' => $label, 'text' => $label]]))->assertOk();

    $automatic = ConversationMessage::query()->where('direction', MessageDirection::Outbound)->sole();
    $conversation->refresh();

    expect($automatic->automatic)->toBeTrue()
        ->and($automatic->type)->toBe(MessageType::Text)
        ->and($automatic->body)->toBe($reply)
        ->and($automatic->status)->toBe(MessageStatus::Pending)
        ->and($automatic->provider_message_id)->toBeNull()
        ->and($automatic->sent_by_user_id)->toBeNull()
        ->and(ConversationMessage::query()->where('direction', MessageDirection::Inbound)->sole()->body)->toBe($label)
        ->and($conversation->unread_count)->toBe(1)
        ->and($conversation->awaiting_reply)->toBeTrue();
    Queue::assertPushed(SendAutoReply::class, 1);
    Queue::assertPushed(SendAutoReply::class, fn (SendAutoReply $job): bool => $job->messageId === $automatic->id
        && $job->afterCommit === true && $job->connection === null && $job->queue === 'whatsapp');
})->with([
    'Elegir horario' => ['Elegir horario', 'Dinos qué día y hora te acomodan.'],
    'Prefiero una llamada' => ['Prefiero una llamada', '¿A qué hora te llamamos?'],
]);

it('does not answer by itself a button tapped in a closed conversation', function (): void {
    prospect(['closed_at' => now()]);

    postMeta(inboxWebhook(['type' => 'button', 'button' => ['text' => 'Elegir horario']]))->assertOk();

    expect(ConversationMessage::query()->where('direction', MessageDirection::Outbound)->count())->toBe(0);
    Queue::assertNotPushed(SendAutoReply::class);
});

it('keeps a text the person writes to a closed conversation as unread, but not awaiting a reply: it cannot be answered', function (): void {
    $conversation = prospect(['closed_at' => now()]);

    postMeta(inboxText('Hola de nuevo'))->assertOk();
    $conversation->refresh();

    expect($conversation->awaiting_reply)->toBeFalse()
        ->and($conversation->unread_count)->toBe(1)
        ->and($conversation->closed_at)->not->toBeNull();
});

it('does not answer by itself any other button nor a text that says the same', function (): void {
    prospect();

    postMeta(inboxWebhook(['type' => 'button', 'button' => ['text' => 'Dejar de recibir']]))->assertOk();
    postMeta(inboxText('Elegir horario', 'wamid.IN2'))->assertOk();

    expect(ConversationMessage::query()->where('direction', MessageDirection::Outbound)->count())->toBe(0);
    Queue::assertNotPushed(SendAutoReply::class);
});

/** The automatic reply of a tapped button, waiting for its job. */
function autoReply(array $conversation = []): ConversationMessage
{
    return ConversationMessage::factory()->for(prospect($conversation))->create([
        'direction' => MessageDirection::Outbound, 'automatic' => true, 'body' => 'Dinos qué día y hora te acomodan.',
        'status' => MessageStatus::Pending, 'provider_message_id' => null,
    ]);
}

function fakeChat(): FakeWhatsAppChat
{
    $chat = new FakeWhatsAppChat;
    app()->instance(WhatsAppChat::class, $chat);

    return $chat;
}

it('sends the automatic reply as free text with its own id, and keeps the id Meta gives it', function (): void {
    $chat = fakeChat();
    $chat->script(SendOutcome::accepted('wamid.fake-chat-1', '5218186875767'));
    $reply = autoReply(['awaiting_reply' => true]);

    app()->call([new SendAutoReply($reply->id), 'handle']);

    expect($chat->sent())->toBe([['kind' => 'text', 'to' => '+528186875767', 'content' => 'Dinos qué día y hora te acomodan.', 'callbackId' => $reply->id]])
        ->and($reply->refresh()->status)->toBe(MessageStatus::Sent)
        ->and($reply->provider_message_id)->toBe('wamid.fake-chat-1')
        ->and($reply->conversation->awaiting_reply)->toBeTrue()
        ->and($reply->conversation->wa_id)->toBe('5218186875767');
});

it('keeps why the automatic reply failed', function (): void {
    $chat = fakeChat();
    $chat->script(SendOutcome::failed(FailureCause::OutsideWindow));
    $reply = autoReply();

    app()->call([new SendAutoReply($reply->id), 'handle']);

    expect($reply->refresh()->status)->toBe(MessageStatus::Failed)
        ->and($reply->failure_cause)->toBe(FailureCause::OutsideWindow)
        ->and($reply->provider_message_id)->toBeNull();
});

it('sends no automatic reply while WhatsApp is paused or the person opted out', function (bool $available, array $optedOut, FailureCause $cause): void {
    $chat = fakeChat();
    $chat->available = $available;
    $chat->optedOut = $optedOut;
    $reply = autoReply();

    app()->call([new SendAutoReply($reply->id), 'handle']);

    expect($chat->sent())->toBe([])
        ->and($reply->refresh()->status)->toBe(MessageStatus::Failed)
        ->and($reply->failure_cause)->toBe($cause);
})->with([
    'paused' => [false, [], FailureCause::Paused],
    'opted out' => [true, ['+528186875767'], FailureCause::OptedOut],
]);

it('sends an automatic reply only once, and never one that is gone', function (): void {
    $chat = fakeChat();
    $reply = autoReply();
    $reply->update(['status' => MessageStatus::Sent]);

    app()->call([new SendAutoReply($reply->id), 'handle']);
    app()->call([new SendAutoReply('2b0f1c9e-4c8d-4a5e-9f3a-1d2e3f4a5b6c'), 'handle']);

    expect($chat->sent())->toBe([]);
});

it('does not take back a status Meta gave the automatic reply before the job kept its id', function (): void {
    $chat = fakeChat();
    $reply = autoReply();
    $chat->script(SendOutcome::accepted('wamid.OUT'));
    ConversationMessage::query()->whereKey($reply->id)->update(['status' => MessageStatus::Delivered->value, 'provider_message_id' => 'wamid.OUT']);

    app()->call([new SendAutoReply($reply->id), 'handle']);

    expect($reply->refresh()->status)->toBe(MessageStatus::Delivered)
        ->and($reply->provider_message_id)->toBe('wamid.OUT');
});

it('works the queue of the conversations on the long connection, in every environment', function (): void {
    expect(config('horizon.defaults.supervisor-conversations'))->toMatchArray(['connection' => 'redis-long', 'queue' => ['conversations'], 'timeout' => 300, 'memory' => 128]);

    foreach (['production', 'staging', 'local'] as $environment) {
        expect(config("horizon.environments.{$environment}"))->toHaveKey('supervisor-conversations');
    }
});

it('waits up to 10 minutes on the queue of the conversations before Horizon reports a long wait: a download takes minutes', function (): void {
    expect(config('horizon.waits'))->toMatchArray(['redis-long:conversations' => 600]);
});

/** A message the staff sent, as its job left it. */
function sentByStaff(MessageStatus $status = MessageStatus::Sent, ?string $wamid = 'wamid.OUT'): ConversationMessage
{
    return ConversationMessage::factory()->for(prospect())->create(['direction' => MessageDirection::Outbound, 'status' => $status, 'provider_message_id' => $wamid]);
}

/** @return array<string, mixed> */
function inboxStatus(string $status, string $wamid = 'wamid.OUT', ?string $callback = null, string $timestamp = '1795000100'): array
{
    $raw = ['id' => $wamid, 'status' => $status, 'timestamp' => $timestamp, 'recipient_id' => '5218186875767'];

    return ['entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [$callback === null ? $raw : [...$raw, 'biz_opaque_callback_data' => $callback]]]]]]]];
}

function chatStatus(string $status, string $wamid = 'wamid.OUT', ?string $callback = null, ?FailureCause $cause = null): ChatStatus
{
    return new ChatStatus($wamid, $callback, $status, 1_795_000_100, $cause?->value);
}

it('places a status that arrives before the id by the id of ours it carries, keeps the id, and leaves nothing in Messaging', function (): void {
    $message = sentByStaff(MessageStatus::Pending, null);

    postMeta(inboxStatus('sent', callback: $message->id))->assertOk();
    postMeta(inboxStatus('delivered'))->assertOk();

    expect($message->refresh()->provider_message_id)->toBe('wamid.OUT')
        ->and($message->status)->toBe(MessageStatus::Delivered)
        ->and(WebhookEvent::query()->count())->toBe(0);
});

it('only moves a status forward, and answers that the message is its even when nothing changes', function (MessageStatus $from, string $to, MessageStatus $expected): void {
    $message = sentByStaff($from);

    expect(app(ChatInbox::class)->status(chatStatus($to)))->toBeTrue()
        ->and($message->refresh()->status)->toBe($expected);
})->with([
    'pending → sent' => [MessageStatus::Pending, 'sent', MessageStatus::Sent],
    'sent → delivered' => [MessageStatus::Sent, 'delivered', MessageStatus::Delivered],
    'sent → read' => [MessageStatus::Sent, 'read', MessageStatus::Read],
    'delivered → read' => [MessageStatus::Delivered, 'read', MessageStatus::Read],
    'delivered, sent again' => [MessageStatus::Delivered, 'sent', MessageStatus::Delivered],
    'read, delivered late' => [MessageStatus::Read, 'delivered', MessageStatus::Read],
    'read, read again' => [MessageStatus::Read, 'read', MessageStatus::Read],
    'failed, delivered late' => [MessageStatus::Failed, 'delivered', MessageStatus::Failed],
    'sent, a status it does not know' => [MessageStatus::Sent, 'deleted', MessageStatus::Sent],
]);

it('fails a message with its cause only while it is not delivered', function (MessageStatus $from, MessageStatus $expected, ?FailureCause $cause): void {
    $message = sentByStaff($from);

    expect(app(ChatInbox::class)->status(chatStatus('failed', cause: FailureCause::SpamLimited)))->toBeTrue()
        ->and($message->refresh()->status)->toBe($expected)
        ->and($message->failure_cause)->toBe($cause);
})->with([
    'pending' => [MessageStatus::Pending, MessageStatus::Failed, FailureCause::SpamLimited],
    'sent' => [MessageStatus::Sent, MessageStatus::Failed, FailureCause::SpamLimited],
    'delivered' => [MessageStatus::Delivered, MessageStatus::Delivered, null],
    'read' => [MessageStatus::Read, MessageStatus::Read, null],
]);

it('does not claim a status of a message that is not one of its', function (): void {
    $message = sentByStaff();
    $inbox = app(ChatInbox::class);

    expect($inbox->status(chatStatus('delivered', 'wamid.OTHER')))->toBeFalse()
        ->and($inbox->status(chatStatus('delivered', 'wamid.OTHER', 'not-a-uuid')))->toBeFalse()
        ->and($inbox->status(chatStatus('delivered', 'wamid.OTHER', '2b0f1c9e-4c8d-4a5e-9f3a-1d2e3f4a5b6c')))->toBeFalse()
        ->and($message->refresh()->status)->toBe(MessageStatus::Sent);
});

it('keeps the id a message already has when a status by our id names another', function (): void {
    $message = sentByStaff();

    app(ChatInbox::class)->status(chatStatus('delivered', 'wamid.OTHER', $message->id));

    expect($message->refresh()->provider_message_id)->toBe('wamid.OUT')
        ->and($message->status)->toBe(MessageStatus::Delivered);
});

it('leaves a failed automatic reply for the staff to retry when its only attempt broke, but never one already sent', function (): void {
    $broken = autoReply();
    $sent = ConversationMessage::factory()->for($broken->conversation)->create(['direction' => MessageDirection::Outbound, 'automatic' => true, 'status' => MessageStatus::Sent]);

    (new SendAutoReply($broken->id))->failed();
    (new SendAutoReply($sent->id))->failed();
    (new SendAutoReply('2b0f1c9e-4c8d-4a5e-9f3a-1d2e3f4a5b6c'))->failed();

    expect($broken->refresh()->status)->toBe(MessageStatus::Failed)
        ->and($broken->failure_cause)->toBe(FailureCause::UnknownError)
        ->and($sent->refresh()->status)->toBe(MessageStatus::Sent);
});
