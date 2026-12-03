<?php

declare(strict_types=1);

use App\Http\Middleware\ForbidWhileImpersonating;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Conversations\Actions\NotifyTeam;
use App\Modules\Conversations\Actions\OpenConversation;
use App\Modules\Conversations\Actions\ReceiveMessage;
use App\Modules\Conversations\Actions\SaveNotificationPreferences;
use App\Modules\Conversations\Jobs\SendTeamNotices;
use App\Modules\Conversations\Jobs\SendTeamWhatsAppNotice;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\StaffNotificationPreference;
use App\Modules\Conversations\Notifications\NewConversationMessage;
use App\Modules\Conversations\Support\ConversationBadgeReader;
use App\Modules\Demos\Models\DemoRequest;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\ChatStatus;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\InboundChatMessage;
use App\Modules\Messaging\Data\SendOutcome;
use App\Modules\Messaging\Support\FakeWhatsAppChat;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Support\Header;
use Inertia\Testing\AssertableInertia as Assert;

mutates(NotifyTeam::class, SendTeamNotices::class, SendTeamWhatsAppNotice::class, SaveNotificationPreferences::class, ConversationBadgeReader::class);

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

it('finds the staff whatever company the worker last worked in: platform roles belong to none', function (): void {
    Notification::fake();
    $admin = superadmin();
    $help = support();
    $tenant = Tenant::factory()->create();
    setPermissionsTeamId($tenant->id);

    sendNotices(noticed()->id);

    Notification::assertSentTo([$admin, $help], NewConversationMessage::class);
    expect(getPermissionsTeamId())->toBe($tenant->id);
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

it('sends the WhatsApp notice to whoever turned it on, with the company only, as a team send the statuses ignore', function (): void {
    Notification::fake();
    $chat = noticeChat();
    $on = superadmin();
    StaffNotificationPreference::factory()->create(['user_id' => $on->id, 'whatsapp' => true, 'whatsapp_phone' => '+525512345678']);
    StaffNotificationPreference::factory()->create(['user_id' => superadmin()->id, 'whatsapp' => false, 'whatsapp_phone' => '+525599998888']);
    StaffNotificationPreference::factory()->create(['user_id' => User::factory()->create()->id, 'whatsapp' => true, 'whatsapp_phone' => '+525577776666']);

    sendNotices(noticed()->id);

    expect($chat->sent())->toHaveCount(1)
        ->and($chat->sent()[0])->toMatchArray(['kind' => 'template', 'to' => '+525512345678', 'content' => 'team_new_message_v1', 'parameters' => ['Acme']])
        ->and($chat->sent()[0]['callbackId'])->toStartWith(ChatStatus::TEAM_CALLBACK_PREFIX);
});

it('sends no WhatsApp notice while its template is not approved, WhatsApp is paused or the phone opted out', function (Closure $turn): void {
    Notification::fake();
    $chat = noticeChat();
    $on = superadmin();
    StaffNotificationPreference::factory()->create(['user_id' => $on->id, 'whatsapp' => true, 'whatsapp_phone' => '+525512345678']);
    $turn($chat);

    sendNotices(noticed()->id);

    expect($chat->sent())->toBe([]);
    Notification::assertSentTo($on, NewConversationMessage::class);
})->with([
    'template not approved' => [fn (FakeWhatsAppChat $chat) => $chat->disabledTemplates = ['team_new_message_v1']],
    'paused' => [fn (FakeWhatsAppChat $chat) => $chat->available = false],
    'off' => [fn (FakeWhatsAppChat $chat) => $chat->enabled = false],
    'opted out' => [fn (FakeWhatsAppChat $chat) => $chat->optedOut = ['+525512345678']],
]);

it('keeps telling the rest when one WhatsApp notice fails', function (): void {
    Notification::fake();
    $chat = noticeChat();
    $chat->script(SendOutcome::failed(FailureCause::ServerError));
    foreach (['+525512345678', '+525587654321'] as $phone) {
        StaffNotificationPreference::factory()->create(['user_id' => superadmin()->id, 'whatsapp' => true, 'whatsapp_phone' => $phone]);
    }

    sendNotices(noticed()->id);

    expect($chat->sent())->toHaveCount(2);
});

it('queues one WhatsApp notice per person who turned it on, by ids only, so a slow send never holds up the rest', function (): void {
    Notification::fake();
    Queue::fake();
    $chat = noticeChat();
    $first = superadmin();
    $second = superadmin();
    foreach ([$first->id => '+525512345678', $second->id => '+525587654321'] as $userId => $phone) {
        StaffNotificationPreference::factory()->create(['user_id' => $userId, 'whatsapp' => true, 'whatsapp_phone' => $phone]);
    }
    $conversation = noticed();

    sendNotices($conversation->id);

    expect($chat->sent())->toBe([]);
    Queue::assertPushed(SendTeamWhatsAppNotice::class, 2);
    foreach ([$first, $second] as $user) {
        Queue::assertPushed(SendTeamWhatsAppNotice::class, fn (SendTeamWhatsAppNotice $job): bool => $job->conversationId === $conversation->id
            && $job->userId === $user->id && $job->afterCommit === true && $job->queue === 'whatsapp' && $job->tries === 1
            && ! str_contains(serialize($job), '55123') && ! str_contains(serialize($job), '55876'));
    }
});

it('reads everything before it queues the first notice: a read that breaks leaves nothing queued for failed() to repeat', function (): void {
    Queue::fake();
    superadmin();
    $chat = Mockery::mock(WhatsAppChat::class);
    $chat->shouldReceive('available')->andThrow(new RuntimeException('meta down'));
    app()->instance(WhatsAppChat::class, $chat);

    expect(fn () => sendNotices(noticed()->id))->toThrow(RuntimeException::class);
    Queue::assertNothingPushed();
});

it('frees the claim when the notices fail before going out, so the next message tells the team', function (): void {
    $conversation = noticed(attributes: ['team_notified_at' => now()]);
    $other = Conversation::factory()->create(['team_notified_at' => now()]);
    Log::spy();

    (new SendTeamNotices($conversation->id))->failed();

    expect($conversation->refresh()->team_notified_at)->toBeNull()
        ->and($other->refresh()->team_notified_at)->not->toBeNull();
    Log::shouldHaveReceived('warning')->with('conversation.team_notice_released', ['conversation_id' => $conversation->id])->once();
});

it('sends a queued WhatsApp notice to the phone the person has when it goes out, and logs it without the phone', function (): void {
    $chat = noticeChat();
    $user = superadmin();
    $preference = StaffNotificationPreference::factory()->create(['user_id' => $user->id, 'whatsapp' => true, 'whatsapp_phone' => '+525512345678']);
    $conversation = noticed();
    $preference->forceFill(['whatsapp_phone' => '+525587654321'])->save();
    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $entry) use (&$lines): void {
        $lines[] = $entry->message.' '.json_encode($entry->context);
    });

    app()->call([new SendTeamWhatsAppNotice($conversation->id, $user->id), 'handle']);

    expect($chat->sent())->toHaveCount(1)
        ->and($chat->sent()[0])->toMatchArray(['kind' => 'template', 'to' => '+525587654321', 'content' => 'team_new_message_v1', 'parameters' => ['Acme']])
        ->and($chat->sent()[0]['callbackId'])->toStartWith(ChatStatus::TEAM_CALLBACK_PREFIX)
        ->and(implode("\n", $lines))->toContain('conversation.team_notice_sent')->toContain('"user_id":'.$user->id)->not->toContain('5587654321');
});

it('sends nothing from a queued WhatsApp notice once the person turned it off, opted out, WhatsApp paused or the conversation went', function (Closure $turn): void {
    $chat = noticeChat();
    $user = superadmin();
    StaffNotificationPreference::factory()->create(['user_id' => $user->id, 'whatsapp' => true, 'whatsapp_phone' => '+525512345678']);
    $conversation = noticed();
    $turn($chat, $user, $conversation);

    app()->call([new SendTeamWhatsAppNotice($conversation->id, $user->id), 'handle']);

    expect($chat->sent())->toBe([]);
})->with([
    'turned off' => [fn (FakeWhatsAppChat $chat, User $user) => StaffNotificationPreference::query()->where('user_id', $user->id)->update(['whatsapp' => false])],
    'opted out' => [fn (FakeWhatsAppChat $chat) => $chat->optedOut = ['+525512345678']],
    'paused' => [fn (FakeWhatsAppChat $chat) => $chat->available = false],
    'template not approved' => [fn (FakeWhatsAppChat $chat) => $chat->disabledTemplates = ['team_new_message_v1']],
    'conversation gone' => [fn (FakeWhatsAppChat $chat, User $user, Conversation $conversation) => $conversation->delete()],
]);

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
    StaffNotificationPreference::factory()->create(['user_id' => superadmin()->id, 'whatsapp' => true, 'whatsapp_phone' => '+525512345678']);
    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $entry) use (&$lines): void {
        $lines[] = $entry->message.' '.json_encode($entry->context);
    });
    $conversation = noticed();

    app(ReceiveMessage::class)->handle(inboundTo($conversation->phone));
    sendNotices($conversation->id);

    expect(implode("\n", $lines))->toContain('conversation.team_notice_queued')
        ->toContain('conversation.team_notice_sent')
        ->toContain('"channel":"whatsapp"')
        ->not->toContain('8186875767')
        ->not->toContain('5512345678');
});

it('shows each person their own notices when the card asks, by default email and browser on and WhatsApp off', function (): void {
    $admin = superadmin();
    StaffNotificationPreference::factory()->create(['user_id' => superadmin()->id, 'email' => false, 'whatsapp' => true, 'whatsapp_phone' => '+525512345678']);

    $this->actingAs($admin)->get(route('conversations.index'))
        ->assertInertia(fn (Assert $page) => $page->missing('notices')->reloadOnly('notices', fn (Assert $reload) => $reload->where('notices', [
            'email' => true, 'browser' => true, 'whatsapp' => false, 'whatsapp_phone' => null, 'whatsapp_offered' => true, 'whatsapp_approved' => true,
        ])));
});

it('says when WhatsApp is not offered, or its template not yet approved', function (): void {
    $chat = noticeChat();
    $chat->disabledTemplates = ['team_new_message_v1'];
    $admin = superadmin();
    StaffNotificationPreference::factory()->create(['user_id' => $admin->id, 'whatsapp' => true, 'whatsapp_phone' => '+525512345678']);

    $this->actingAs($admin)->get(route('conversations.index'))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly('notices', fn (Assert $reload) => $reload->where('notices.whatsapp', true)
            ->where('notices.whatsapp_phone', '+525512345678')
            ->where('notices.whatsapp_approved', false)));

    $chat->enabled = false;
    $this->actingAs($admin)->get(route('conversations.index'))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly('notices', fn (Assert $reload) => $reload->where('notices.whatsapp_offered', false)));
});

it('saves a person\'s notices, the phone in E.164, and changes the same row the next time', function (): void {
    $user = support();

    $this->actingAs($user)->from(route('conversations.index'))
        ->put(route('conversations.notices'), ['email' => '0', 'browser' => '1', 'whatsapp' => '1', 'whatsapp_phone' => '55 1234 5678'])
        ->assertRedirect(route('conversations.index'))
        ->assertSessionHasNoErrors();
    $this->actingAs($user)->put(route('conversations.notices'), ['email' => '1', 'browser' => '0', 'whatsapp' => '0', 'whatsapp_phone' => ''])
        ->assertSessionHasNoErrors();

    $preference = StaffNotificationPreference::query()->sole();
    expect($preference->user_id)->toBe($user->id)
        ->and($preference->email)->toBeTrue()
        ->and($preference->browser)->toBeFalse()
        ->and($preference->whatsapp)->toBeFalse()
        ->and($preference->whatsapp_phone)->toBeNull();

    $this->actingAs($user)->put(route('conversations.notices'), ['email' => '0', 'browser' => '1', 'whatsapp' => '1', 'whatsapp_phone' => '+52 55 1234 5678']);
    expect($preference->refresh()->whatsapp_phone)->toBe('+525512345678')->and($preference->email)->toBeFalse();
});

it('saves email and the browser alone while WhatsApp is off, keeping what WhatsApp had', function (): void {
    noticeChat()->enabled = false;
    $user = superadmin();
    StaffNotificationPreference::factory()->create(['user_id' => $user->id, 'whatsapp' => true, 'whatsapp_phone' => '+525512345678']);

    $this->actingAs($user)->put(route('conversations.notices'), ['email' => '0', 'browser' => '0'])->assertSessionHasNoErrors();

    $preference = StaffNotificationPreference::query()->sole();
    expect($preference->email)->toBeFalse()
        ->and($preference->browser)->toBeFalse()
        ->and($preference->whatsapp)->toBeTrue()
        ->and($preference->whatsapp_phone)->toBe('+525512345678');
});

it('refuses WhatsApp without a phone, or with what is no phone, and saves nothing', function (string $phone): void {
    $this->actingAs(superadmin())->put(route('conversations.notices'), ['email' => '1', 'browser' => '1', 'whatsapp' => '1', 'whatsapp_phone' => $phone])
        ->assertSessionHasErrors('whatsapp_phone');

    expect(StaffNotificationPreference::query()->count())->toBe(0);
})->with(['empty' => [''], 'not a phone' => ['12']]);

it('lets only whoever attends conversations save notices: anyone else gets a 404 before validation', function (): void {
    $this->put(route('conversations.notices'), [])->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->put(route('conversations.notices'), [])
        ->assertNotFound()
        ->assertSessionHasNoErrors();
});

it('keeps a person\'s notices out of reach of whoever works as them', function (): void {
    expect(ForbidWhileImpersonating::protectedRoutes())->toContain('conversations.notices');
});

it('logs the saved notices by their switches, never the phone', function (): void {
    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $entry) use (&$lines): void {
        $lines[] = $entry->message.' '.json_encode($entry->context);
    });

    $this->actingAs(superadmin())->put(route('conversations.notices'), ['email' => '1', 'browser' => '1', 'whatsapp' => '1', 'whatsapp_phone' => '+525512345678']);

    expect(implode("\n", $lines))->toContain('conversation.notices_saved')
        ->toContain('"by_email":true')
        ->toContain('"by_whatsapp":true')
        ->not->toContain('5512345678');
});

/** The console's poll of the menu's count and whether to tell it in the browser, from any page of the console. */
function noticePoll(string $only = 'conversations,conversationNotices'): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()), Header::PARTIAL_COMPONENT => 'demos/index', Header::PARTIAL_ONLY => $only];
}

it('tells the console\'s poll, from the shared props alone, the count and whether this person wants it told in the browser', function (): void {
    $admin = superadmin();
    $quiet = support();
    StaffNotificationPreference::factory()->create(['user_id' => $quiet->id, 'browser' => false]);
    $conversation = noticed(attributes: ['unread_count' => 2]);

    $this->actingAs($admin)->get(route('demo-requests.index'), noticePoll())
        ->assertOk()
        ->assertJsonPath('props.conversations', ['unread' => 1])
        ->assertJsonPath('props.conversationNotices', ['browser' => true])
        ->assertJsonMissingPath('props.requests');
    $this->actingAs($quiet)->get(route('conversations.index', ['c' => $conversation->id]), [...noticePoll('conversationNotices,conversations'), Header::PARTIAL_COMPONENT => 'conversations/index'])
        ->assertJsonPath('props.conversationNotices', ['browser' => false]);

    expect(AuditEntry::query()->where('event', 'conversation.opened')->count())->toBe(0);
});

it('asks nothing of the notices with a page: only the poll does', function (): void {
    $page = $this->actingAs(superadmin())->get(route('demo-requests.index'))->viewData('page');

    expect($page['props'])->not->toHaveKey('conversationNotices');
});

it('answers the poll with the page itself when it asks for anything beyond the conversations', function (): void {
    $this->actingAs(superadmin())->get(route('conversations.index'), [...noticePoll('conversationNotices,inbox'), Header::PARTIAL_COMPONENT => 'conversations/index'])
        ->assertJsonPath('component', 'conversations/index')
        ->assertJsonPath('props.inbox.total', 0);
});

function sendNotices(string $conversationId): void
{
    app()->call([new SendTeamNotices($conversationId), 'handle']);
}
