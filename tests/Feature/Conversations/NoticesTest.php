<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Conversations\Actions\NotifyTeam;
use App\Modules\Conversations\Actions\OpenConversation;
use App\Modules\Conversations\Actions\ReceiveMessage;
use App\Modules\Conversations\Jobs\SendTeamNotices;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\StaffNotificationPreference;
use App\Modules\Conversations\Notifications\NewConversationMessage;
use App\Modules\Demos\Models\DemoRequest;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\InboundChatMessage;
use App\Modules\Messaging\Support\FakeWhatsAppChat;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(NotifyTeam::class, SendTeamNotices::class);

function noticeChat(): FakeWhatsAppChat
{
    $chat = new FakeWhatsAppChat;
    app()->instance(WhatsAppChat::class, $chat);

    return $chat;
}

/** A conversation with Acme, from a demo request owned by `$owner` (or nobody). */
function noticed(?User $owner = null, array $attributes = []): Conversation
{
    $request = DemoRequest::factory()->create();
    $request->forceFill(['owner_user_id' => $owner?->id])->save();

    return Conversation::factory()->create(['demo_request_id' => $request->id, 'company' => 'Acme', 'phone' => '+528186875767', ...$attributes]);
}

function inboundTo(string $phone, string $wamid = 'wamid.N1', string $text = 'Hola, ¿qué días tienen?'): InboundChatMessage
{
    return new InboundChatMessage($wamid, $phone, 'text', $text, null, null, null, now()->getTimestamp(), false, false);
}

beforeEach(function (): void {
    noticeChat();
});

it('tells the team of the first unread message, once, until someone opens the conversation', function (): void {
    Queue::fake();
    $conversation = noticed();

    app(ReceiveMessage::class)->handle(inboundTo($conversation->phone, 'wamid.N1'));
    app(ReceiveMessage::class)->handle(inboundTo($conversation->phone, 'wamid.N2'));

    Queue::assertPushed(SendTeamNotices::class, 1);
    Queue::assertPushed(SendTeamNotices::class, fn (SendTeamNotices $job): bool => $job->conversationId === $conversation->id
        && $job->afterCommit === true && $job->queue === 'whatsapp');
    expect($conversation->refresh()->team_notified_at)->not->toBeNull();

    app(OpenConversation::class)->handle($conversation, superadmin()->id);
    app(ReceiveMessage::class)->handle(inboundTo($conversation->phone, 'wamid.N3'));

    Queue::assertPushed(SendTeamNotices::class, 2);
});

it('claims the notice in the database: two webhooks at once, holding the same conversation, tell the team once', function (): void {
    Queue::fake();
    $conversation = noticed();
    $same = Conversation::query()->findOrFail($conversation->id);

    app(NotifyTeam::class)->handle($conversation);
    app(NotifyTeam::class)->handle($same);

    Queue::assertPushed(SendTeamNotices::class, 1);
});

it('tells nobody of a message Meta delivers twice, nor of a phone without a conversation', function (): void {
    Queue::fake();
    $conversation = noticed(attributes: ['team_notified_at' => null]);
    app(ReceiveMessage::class)->handle(inboundTo($conversation->phone, 'wamid.N1'));
    Conversation::query()->whereKey($conversation->id)->update(['team_notified_at' => null]);

    app(ReceiveMessage::class)->handle(inboundTo($conversation->phone, 'wamid.N1'));
    app(ReceiveMessage::class)->handle(inboundTo('+525511112222', 'wamid.N9'));

    Queue::assertPushed(SendTeamNotices::class, 1);
});

it('mails the owner of the request and the superadmins, not the rest of support', function (): void {
    Notification::fake();
    $owner = support();
    $admin = superadmin();
    $other = support();

    sendNotices(noticed($owner)->id);

    Notification::assertSentTo([$owner, $admin], NewConversationMessage::class);
    Notification::assertNotSentTo($other, NewConversationMessage::class);
});

it('mails the superadmins and support when the request has no owner', function (): void {
    Notification::fake();
    $admin = superadmin();
    $help = support();
    $nobody = User::factory()->create();

    sendNotices(noticed()->id);

    Notification::assertSentTo([$admin, $help], NewConversationMessage::class);
    Notification::assertNotSentTo($nobody, NewConversationMessage::class);
});

it('tells only whoever attends conversations: an owner who no longer does is left out', function (): void {
    Notification::fake();
    $gone = User::factory()->create();
    $admin = superadmin();

    sendNotices(noticed($gone)->id);

    Notification::assertSentTo($admin, NewConversationMessage::class);
    Notification::assertNotSentTo($gone, NewConversationMessage::class);
});

it('mails nobody who turned the email off, and everybody else by default', function (): void {
    Notification::fake();
    $quiet = superadmin();
    $default = superadmin();
    StaffNotificationPreference::factory()->create(['user_id' => $quiet->id, 'email' => false]);

    sendNotices(noticed()->id);

    Notification::assertNotSentTo($quiet, NewConversationMessage::class);
    Notification::assertSentTo($default, NewConversationMessage::class);
});

it('does nothing for a conversation deleted before its notice went out', function (): void {
    Notification::fake();
    superadmin();
    $conversation = noticed();
    $conversation->delete();

    sendNotices($conversation->id);

    Notification::assertNothingSent();
});

it('names only the company in the email, never the message nor the phone, and opens the conversation', function (): void {
    $conversation = noticed();
    $notice = new NewConversationMessage('Acme', $conversation->id);
    $mail = $notice->toMail(new AnonymousNotifiable);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Mensaje nuevo de Acme')
        ->and($mail->actionUrl)->toBe(route('conversations.open', $conversation->id))
        ->and($html)->not->toContain('8186875767')
        ->and($html)->not->toContain('qué días')
        ->and($notice->mailBag())->toBe(MailBag::ESSENTIAL)
        ->and($notice->tries)->toBe(3)
        ->and($notice->backoff())->toBe([60, 300])
        ->and($notice->via(new AnonymousNotifiable))->toBe(['mail']);
});

it('logs the notices by ids, never the phone', function (): void {
    Notification::fake();
    Queue::fake();
    superadmin();
    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $entry) use (&$lines): void {
        $lines[] = $entry->message.' '.json_encode($entry->context);
    });
    $conversation = noticed();

    app(ReceiveMessage::class)->handle(inboundTo($conversation->phone));
    sendNotices($conversation->id);

    expect(implode("\n", $lines))->toContain('conversation.team_notice_queued')
        ->toContain('conversation.team_notice_sent')
        ->not->toContain('8186875767');
});

function sendNotices(string $conversationId): void
{
    app()->call([new SendTeamNotices($conversationId), 'handle']);
}
