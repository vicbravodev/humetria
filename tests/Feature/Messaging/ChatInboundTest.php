<?php

declare(strict_types=1);

use App\Modules\Messaging\Actions\ForgetRecipient;
use App\Modules\Messaging\Actions\HandleMetaEvents;
use App\Modules\Messaging\Actions\LiftOptOut;
use App\Modules\Messaging\Actions\RecordOptOut;
use App\Modules\Messaging\Actions\ReplayOrphanEvents;
use App\Modules\Messaging\Actions\WatchFailures;
use App\Modules\Messaging\Contracts\ChannelConsent;
use App\Modules\Messaging\Contracts\ChannelPicker;
use App\Modules\Messaging\Contracts\ChatInbox;
use App\Modules\Messaging\Contracts\PlatformDeliveries;
use App\Modules\Messaging\Data\ChatReceipt;
use App\Modules\Messaging\Data\ChatStatus;
use App\Modules\Messaging\Data\ChatTraffic;
use App\Modules\Messaging\Data\InboundChatMessage;
use App\Modules\Messaging\Jobs\SendWhatsAppServiceReply;
use App\Modules\Messaging\Models\OptOut;
use App\Modules\Messaging\Models\Pause;
use App\Modules\Messaging\Models\WebhookEvent;
use App\Modules\Messaging\Providers\MessagingServiceProvider;
use App\Modules\Messaging\Support\ChannelRules;
use App\Modules\Messaging\Support\CloudApiWhatsAppChat;
use App\Modules\Messaging\Support\NullChatInbox;
use App\Modules\Messaging\Support\PlatformTraffic;
use App\Modules\Messaging\Support\RecipientHash;
use App\Modules\Messaging\Support\TemplateButton;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Messaging\DeliveryEventFactory;
use Database\Factories\Messaging\DeliveryFactory;
use Database\Factories\Messaging\OptOutFactory;
use Database\Factories\Messaging\WebhookEventFactory;
use Database\Factories\Tenancy\TenantChannelFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

mutates(HandleMetaEvents::class, ReplayOrphanEvents::class, WatchFailures::class, ForgetRecipient::class, NullChatInbox::class, MessagingServiceProvider::class, RecordOptOut::class, LiftOptOut::class, ChannelRules::class, PlatformTraffic::class, CloudApiWhatsAppChat::class);

/** A ChatInbox that answers what it is told and remembers what it was offered, and at which transaction level. */
final class RecordingChatInbox implements ChatInbox
{
    /** @var list<InboundChatMessage> */
    public array $received = [];

    /** @var list<ChatStatus> */
    public array $statuses = [];

    public int $level = 0;

    public int $statusLevel = 0;

    /** @var list<string> */
    public array $forgotten = [];

    public function __construct(
        public ChatReceipt $receipt = ChatReceipt::Stored,
        public bool $mine = false,
        public ChatTraffic $traffic = new ChatTraffic(0, 0),
    ) {}

    public function receive(InboundChatMessage $message): ChatReceipt
    {
        $this->received[] = $message;
        $this->level = DB::transactionLevel();

        return $this->receipt;
    }

    public function status(ChatStatus $status): bool
    {
        $this->statuses[] = $status;
        $this->statusLevel = DB::transactionLevel();

        return $this->mine;
    }

    public ?DateTimeInterface $since = null;

    public function trafficSince(DateTimeInterface $since): ChatTraffic
    {
        $this->since = $since;

        return $this->traffic;
    }

    public function forget(string $e164): int
    {
        $this->forgotten[] = $e164;

        return 3;
    }
}

beforeEach(function (): void {
    config(['whatsapp.app_secrets' => [META_SECRET], 'messaging.recipient_keys' => [1 => base64_encode('a-key')]]);
    Http::preventStrayRequests();
    Http::fake();
    Queue::fake();
});

function chatInbox(ChatReceipt $receipt = ChatReceipt::Stored, bool $mine = false): RecordingChatInbox
{
    $inbox = new RecordingChatInbox($receipt, $mine);
    app()->instance(ChatInbox::class, $inbox);

    return $inbox;
}

/**
 * @param  array<string, mixed>  $message  what Meta sends in one `messages[]` element, besides from, id and timestamp
 * @return array<string, mixed>
 */
function chatMessage(array $message, string $id = 'wamid.CHAT1', string $from = '5218186875767'): array
{
    return ['entry' => [['changes' => [['field' => 'messages', 'value' => ['messages' => [['from' => $from, 'id' => $id, 'timestamp' => '1795000000', ...$message]]]]]]]];
}

/** @return array<string, mixed> */
function chatText(string $text, string $id = 'wamid.CHAT1'): array
{
    return chatMessage(['type' => 'text', 'text' => ['body' => $text]], $id);
}

it('binds a null inbox that owns no phone, no status, no traffic and forgets nothing', function (): void {
    // Conversations binds its own: without it, Messaging's is the one left.
    app()->offsetUnset(ChatInbox::class);
    (new MessagingServiceProvider(app()))->register();
    $inbox = app(ChatInbox::class);
    $message = new InboundChatMessage('wamid.X', '+528186875767', 'text', 'hola', null, null, null, 1_795_000_000, false, false);

    expect($inbox)->toBeInstanceOf(NullChatInbox::class)
        ->and($inbox->receive($message))->toBe(ChatReceipt::NotMine)
        ->and($inbox->status(new ChatStatus('wamid.X', null, 'sent', 1_795_000_000, null)))->toBeFalse()
        ->and($inbox->trafficSince(now()))->toEqual(new ChatTraffic(0, 0))
        ->and($inbox->forget('+528186875767'))->toBe(0);
});

it('does not replace the inbox of a module that bound it, whichever provider registers first', function (): void {
    $inbox = chatInbox();

    (new MessagingServiceProvider(app()))->register();

    expect(app(ChatInbox::class))->toBe($inbox);
});

it('offers a text to the conversations, with the phone in E.164, inside the transaction of the webhook', function (): void {
    $inbox = chatInbox();
    $outer = DB::transactionLevel();

    postMeta(chatText('Hola, ¿qué días tienen?'))->assertOk();

    expect($inbox->received)->toEqual([new InboundChatMessage('wamid.CHAT1', '+528186875767', 'text', 'Hola, ¿qué días tienen?', null, null, null, 1_795_000_000, false, false)])
        ->and($inbox->level)->toBe($outer + 1);
});

it('offers a phone of another country as it is', function (): void {
    $inbox = chatInbox();

    postMeta(chatMessage(['type' => 'text', 'text' => ['body' => 'Hi']], from: '14155550123'));

    expect($inbox->received[0]->phone ?? null)->toBe('+14155550123');
});

it('offers a file by its media id, mime, name and caption', function (): void {
    $inbox = chatInbox();

    postMeta(chatMessage(['type' => 'document', 'document' => ['id' => 'media-1', 'mime_type' => 'application/pdf', 'filename' => 'cotizacion.pdf', 'caption' => 'La cotización']]));
    postMeta(chatMessage(['type' => 'image', 'image' => ['id' => 'media-2', 'mime_type' => 'image/jpeg']], 'wamid.CHAT2'));

    expect($inbox->received)->toEqual([
        new InboundChatMessage('wamid.CHAT1', '+528186875767', 'document', 'La cotización', 'media-1', 'application/pdf', 'cotizacion.pdf', 1_795_000_000, false, false),
        new InboundChatMessage('wamid.CHAT2', '+528186875767', 'image', null, 'media-2', 'image/jpeg', null, 1_795_000_000, false, false),
    ]);
});

it('offers a tapped button by its label, and a message of a type it does not read with neither text nor file', function (): void {
    $inbox = chatInbox();

    postMeta(chatMessage(['type' => 'button', 'button' => ['payload' => 'Elegir horario', 'text' => 'Elegir horario']]));
    postMeta(chatMessage(['type' => 'location', 'location' => ['latitude' => 25.6, 'longitude' => -100.3]], 'wamid.CHAT2'));

    expect($inbox->received)->toEqual([
        new InboundChatMessage('wamid.CHAT1', '+528186875767', 'button', 'Elegir horario', null, null, null, 1_795_000_000, false, false),
        new InboundChatMessage('wamid.CHAT2', '+528186875767', 'location', null, null, null, null, 1_795_000_000, false, false),
    ]);
});

it('says whether the message is a STOP, a tap on «Dejar de recibir» or an ALTA', function (): void {
    $inbox = chatInbox(ChatReceipt::Duplicate);

    postMeta(chatText('Baja.'));
    postMeta(chatMessage(['type' => 'button', 'button' => ['text' => TemplateButton::OPT_OUT_LABEL]], 'wamid.CHAT2'));
    postMeta(chatText('alta', 'wamid.CHAT3'));

    expect(array_map(fn (InboundChatMessage $m): array => [$m->isStop, $m->isStart], $inbox->received))->toBe([[true, false], [true, false], [false, true]]);
});

it('does not offer a reaction, a message without an id, or one without a phone', function (): void {
    $inbox = chatInbox();

    postMeta(chatMessage(['type' => 'reaction', 'reaction' => ['message_id' => 'wamid.OUT', 'emoji' => '👍']]));
    postMeta(['entry' => [['changes' => [['field' => 'messages', 'value' => ['messages' => [['from' => '5218186875767', 'type' => 'text', 'text' => ['body' => 'hola']]]]]]]]]);
    postMeta(chatMessage(['type' => 'text', 'text' => ['body' => 'hola']], 'wamid.CHAT2', 'garbage'));

    expect($inbox->received)->toBe([]);
});

it('writes nothing for a message of a phone without a conversation', function (): void {
    chatInbox(ChatReceipt::NotMine);

    postMeta(chatText('Hola'));

    expect(WebhookEvent::query()->count())->toBe(0)->and(OptOut::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('keeps today\'s STOP for a phone without a conversation: a global opt-out, its id and the notices confirmation', function (): void {
    chatInbox(ChatReceipt::NotMine);

    postMeta(chatText('STOP'));

    expect(OptOut::query()->sole()->tenant_id)->toBeNull()
        ->and(WebhookEvent::query()->pluck('event_id')->all())->toBe(['message:wamid.CHAT1']);
    Queue::assertPushed(SendWhatsAppServiceReply::class, fn (SendWhatsAppServiceReply $job): bool => $job->kind === 'opted_out');
});

it('keeps no trace in Messaging of a message the conversations stored', function (): void {
    chatInbox(ChatReceipt::Stored);

    postMeta(chatText('Hola'));

    expect(WebhookEvent::query()->count())->toBe(0)->and(OptOut::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('does nothing with a STOP or an ALTA the conversations had already stored', function (): void {
    chatInbox(ChatReceipt::Duplicate);
    OptOut::factory()->global()->create(['recipient_hash' => (new RecipientHash)->current('+528186875767')['hash']]);

    postMeta(chatText('STOP'));
    postMeta(chatText('ALTA', 'wamid.CHAT2'));

    expect(OptOut::query()->count())->toBe(1)->and(WebhookEvent::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

const CHAT_PHONE = '+528186875767';

function chatOptOut(string $phone = CHAT_PHONE): OptOut
{
    return OptOutFactory::new()->chat()->createOne(['recipient_hash' => (new RecipientHash)->current($phone)['hash']]);
}

function refusedChatRow(Closure $insert): string
{
    try {
        DB::transaction($insert);
    } catch (QueryException $e) {
        return $e->getMessage();
    }

    return '';
}

it('keeps the opt-out of a conversation apart: one per phone, for no company, beside the notices one', function (): void {
    $hash = (new RecipientHash)->current(CHAT_PHONE)['hash'];
    OptOutFactory::new()->global()->createOne(['recipient_hash' => $hash]);
    chatOptOut();

    expect(OptOut::query()->where('recipient_hash', $hash)->pluck('scope')->sort()->values()->all())->toBe(['chat', 'notices'])
        ->and(refusedChatRow(fn () => chatOptOut()))->toContain('unique')
        ->and(refusedChatRow(fn () => OptOutFactory::new()->createOne(['scope' => 'chat'])))->toContain('messaging_opt_outs_chat_check')
        ->and(refusedChatRow(fn () => OptOutFactory::new()->global()->createOne(['scope' => 'everything'])))->toContain('messaging_opt_outs_scope_check');
});

it('records the global STOP of a phone whose conversation was closed', function (): void {
    chatOptOut();

    expect(app(RecordOptOut::class)->handle(CHAT_PHONE, 'stop'))->toBe(1)
        ->and(OptOut::query()->where('scope', 'notices')->sole()->tenant_id)->toBeNull();
});

it('does not lift the opt-out of a conversation with an ALTA of the notices', function (): void {
    chatOptOut();

    expect(app(LiftOptOut::class)->handle(CHAT_PHONE))->toBe(0)->and(OptOut::query()->sole()->scope)->toBe('chat');
});

it('does not stop the notices of any company for the opt-out of a conversation', function (): void {
    config(['whatsapp.enabled' => true, 'whatsapp.paused' => false]);
    $tenant = Tenant::factory()->create();
    TenantChannelFactory::new()->for($tenant)->whatsAppEnabled()->create();
    workIn($tenant);
    chatOptOut();

    expect(app(ChannelConsent::class)->canSend($tenant->id, 'whatsapp', CHAT_PHONE))->toBeTrue()
        ->and(app(ChannelPicker::class)->route(null, CHAT_PHONE))->toBe(['whatsapp' => CHAT_PHONE]);
});

it('does not count the opt-out of a conversation among the opt-outs of the notices', function (): void {
    chatOptOut();
    OptOutFactory::new()->global()->createOne();

    expect((array) app(PlatformDeliveries::class)->optOuts())->toMatchArray(['everyCompany' => 1, 'oneCompany' => 0, 'lastThirtyDays' => 1]);
});

it('tells the conversations a phone opted out of them', function (): void {
    config(['whatsapp.enabled' => true]);
    chatOptOut();

    expect(app(CloudApiWhatsAppChat::class)->optedOut(CHAT_PHONE))->toBeTrue()
        ->and(app(CloudApiWhatsAppChat::class)->optedOut('+528100000000'))->toBeFalse();
});

function wroteToChatPhone(Tenant $tenant): void
{
    DeliveryFactory::new()->create(['tenant_id' => $tenant->id, 'recipient_hash' => (new RecipientHash)->current(CHAT_PHONE)['hash']]);
}

function repliedOnce(string $kind): void
{
    Queue::assertPushed(SendWhatsAppServiceReply::class, 1);
    Queue::assertPushed(SendWhatsAppServiceReply::class, fn (SendWhatsAppServiceReply $job): bool => $job->kind === $kind && $job->to === CHAT_PHONE);
}

it('has the texts that close and reopen a conversation', function (): void {
    $fresh = require base_path('config/whatsapp.php');

    expect($fresh['replies']['chat_closed'])->toBe('Listo, ya no te escribiremos sobre tu demo. Si cambias de opinión, responde ALTA.')
        ->and($fresh['replies']['chat_reopened'])->toBe('Listo, retomamos la conversación sobre tu demo.');
});

it('closes the conversation of a STOP of a prospect no company wrote to, with no opt-out of the notices at all', function (): void {
    chatInbox(ChatReceipt::Stored);

    postMeta(chatText('STOP'))->assertOk();

    expect(OptOut::query()->where('scope', 'notices')->count())->toBe(0)
        ->and(OptOut::query()->sole()->only(['tenant_id', 'scope', 'recipient_hash']))->toBe(['tenant_id' => null, 'scope' => 'chat', 'recipient_hash' => (new RecipientHash)->current(CHAT_PHONE)['hash']])
        ->and(WebhookEvent::query()->count())->toBe(0);
    repliedOnce('chat_closed');
});

it('opts a conversation phone out of the companies that wrote to it, never of every company, and confirms it as a notices opt-out', function (): void {
    chatInbox(ChatReceipt::Stored);
    [$a, $b] = [Tenant::factory()->create(), Tenant::factory()->create()];
    wroteToChatPhone($a);

    postMeta(chatMessage(['type' => 'button', 'button' => ['text' => TemplateButton::OPT_OUT_LABEL]]))->assertOk();

    expect(OptOut::query()->where('scope', 'notices')->pluck('tenant_id')->all())->toBe([$a->id])
        ->and(OptOut::query()->where('scope', 'chat')->count())->toBe(1);
    repliedOnce('opted_out');
});

it('closes the conversation again without a second row', function (): void {
    chatInbox(ChatReceipt::Stored);

    postMeta(chatText('STOP'));
    postMeta(chatText('Cancelar', 'wamid.CHAT2'));

    expect(OptOut::query()->count())->toBe(1);
});

it('reopens the conversation with an ALTA', function (): void {
    chatInbox(ChatReceipt::Stored);
    chatOptOut();

    postMeta(chatText('ALTA'))->assertOk();

    expect(OptOut::query()->count())->toBe(0)->and(WebhookEvent::query()->count())->toBe(0);
    repliedOnce('chat_reopened');
});

it('lifts the opt-outs of the companies too with the ALTA of a conversation, and confirms it as a notices one', function (): void {
    chatInbox(ChatReceipt::Stored);
    chatOptOut();
    OptOutFactory::new()->createOne(['recipient_hash' => (new RecipientHash)->current(CHAT_PHONE)['hash']]);

    postMeta(chatText('Start'));

    expect(OptOut::query()->count())->toBe(0);
    repliedOnce('opted_in');
});

it('answers nothing to a message of a conversation that is neither a STOP nor an ALTA', function (): void {
    chatInbox(ChatReceipt::Stored);
    chatOptOut();

    postMeta(chatText('Ya no me interesa'));

    expect(OptOut::query()->count())->toBe(1);
    Queue::assertNothingPushed();
});

it('undoes the whole STOP of a conversation when it fails halfway, so the retry of Meta is processed', function (): void {
    chatInbox(ChatReceipt::Stored);
    $tenant = Tenant::factory()->create();
    wroteToChatPhone($tenant);
    $failed = false;
    // The chat row goes first; the opt-out of the company, after it, fails once.
    OptOut::creating(function (OptOut $row) use (&$failed): void {
        if ($row->tenant_id !== null && ! $failed) {
            $failed = true;

            throw new RuntimeException('boom');
        }
    });

    expect(postMeta(chatText('STOP'))->getStatusCode())->toBe(500)
        ->and(OptOut::query()->count())->toBe(0);
    Queue::assertNothingPushed();

    postMeta(chatText('STOP'))->assertOk();

    expect(OptOut::query()->orderBy('scope')->get()->map->only(['tenant_id', 'scope'])->all())->toBe([['tenant_id' => null, 'scope' => 'chat'], ['tenant_id' => $tenant->id, 'scope' => 'notices']]);
    repliedOnce('opted_out');
});

it('logs the close and the reopening of a conversation with neither the phone, the text nor the id', function (): void {
    chatInbox(ChatReceipt::Stored);
    Log::spy();

    postMeta(chatText('STOP', 'wamid.SECRET1'));
    postMeta(chatText('ALTA', 'wamid.SECRET2'));

    Log::shouldHaveReceived('info')->with('whatsapp.chat_closed')->once();
    Log::shouldHaveReceived('info')->with('whatsapp.chat_reopened')->once();
    Log::shouldNotHaveReceived('info', fn (mixed ...$args): bool => str_contains(json_encode($args, JSON_THROW_ON_ERROR), '8186875767')
        || str_contains(json_encode($args, JSON_THROW_ON_ERROR), 'SECRET') || str_contains(json_encode($args, JSON_THROW_ON_ERROR), 'STOP'));
});

it('never opts out of every company when told not to, and says so', function (): void {
    expect(app(RecordOptOut::class)->handle(CHAT_PHONE, 'stop', allowGlobal: false))->toBe(0)
        ->and(OptOut::query()->count())->toBe(0);
});

/** @return array<string, mixed> */
function chatStatusPayload(string $wamid, string $status, ?string $callback = null, ?int $code = null): array
{
    return ['entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [array_filter([
        'id' => $wamid,
        'status' => $status,
        'timestamp' => '1795000300',
        'recipient_id' => '5218186875767',
        'biz_opaque_callback_data' => $callback,
        'errors' => $code === null ? null : [['code' => $code]],
    ], fn ($v): bool => $v !== null)]]]]]]];
}

it('offers a status of a message that is no delivery to the conversations, and keeps no orphan when it is theirs', function (): void {
    $inbox = chatInbox(mine: true);

    postMeta(chatStatusPayload('wamid.OUT', 'delivered', 'our-message-id'))->assertOk();

    expect($inbox->statuses)->toEqual([new ChatStatus('wamid.OUT', 'our-message-id', 'delivered', 1_795_000_300, null)])
        ->and(WebhookEvent::query()->count())->toBe(0);
});

it('offers a failure with its cause, and one without a code as unknown', function (): void {
    $inbox = chatInbox(mine: true);

    postMeta(chatStatusPayload('wamid.OUT', 'failed', code: 131026));
    postMeta(chatStatusPayload('wamid.OUT2', 'failed'));

    expect(array_map(fn (ChatStatus $s): ?string => $s->failureCause, $inbox->statuses))->toBe(['no_whatsapp_account', 'unknown_error']);
});

it('keeps the status as an orphan, as today, when it is not of a conversation either', function (): void {
    chatInbox(mine: false);

    postMeta(chatStatusPayload('wamid.LATE', 'read'));

    expect(WebhookEvent::query()->whereNotNull('orphan')->sole()->event_id)->toBe('status:wamid.LATE:read:1795000300');
});

it('does not offer the status of a delivery of a company', function (): void {
    $inbox = chatInbox(mine: true);
    DeliveryFactory::new()->create(['provider_message_id' => 'wamid.N', 'status' => 'sent', 'accepted_at' => now()]);

    postMeta(chatStatusPayload('wamid.N', 'delivered'));

    expect($inbox->statuses)->toBe([]);
});

it('ignores, without keeping anything, the statuses of the notices to the team', function (): void {
    $inbox = chatInbox(mine: false);
    Log::spy();

    postMeta(chatStatusPayload('wamid.TEAM', 'delivered', ChatStatus::TEAM_CALLBACK_PREFIX.Str::uuid()->toString()))->assertOk();
    app(ReplayOrphanEvents::class)->handle();

    expect(WebhookEvent::query()->count())->toBe(0)->and($inbox->statuses)->toBe([]);
    Log::shouldNotHaveReceived('info', ['whatsapp.orphans_discarded', Mockery::any()]);
});

it('gives an orphan to the conversations when its message was stored after the status arrived', function (): void {
    config(['messaging.orphan_minutes' => 60]);
    Log::spy();
    $orphan = WebhookEventFactory::new()->create(['provider' => 'meta', 'orphan' => ['provider_message_id' => 'wamid.RACE', 'callback_id' => 'our-id', 'status' => 'failed', 'timestamp' => 1_795_000_300, 'error_code' => 131048], 'received_at' => now()->subMinutes(61)]);
    $inbox = chatInbox(mine: true);

    expect(app(ReplayOrphanEvents::class)->handle())->toBe(1)
        ->and($inbox->statuses)->toEqual([new ChatStatus('wamid.RACE', 'our-id', 'failed', 1_795_000_300, 'spam_limited')])
        ->and($orphan->refresh()->processed_at)->not->toBeNull();
    Log::shouldNotHaveReceived('info', ['whatsapp.orphans_discarded', Mockery::any()]);
});

it('gives an orphan to the conversations inside a transaction, so their row locks hold', function (): void {
    WebhookEventFactory::new()->create(['provider' => 'meta', 'orphan' => ['provider_message_id' => 'wamid.RACE', 'callback_id' => 'our-id', 'status' => 'read', 'timestamp' => 1_795_000_300, 'error_code' => null]]);
    $inbox = chatInbox(mine: true);
    $outer = DB::transactionLevel();

    app(ReplayOrphanEvents::class)->handle();

    expect($inbox->statuses)->toHaveCount(1)->and($inbox->statusLevel)->toBe($outer + 1);
});

it('still discards an old orphan that is not of a conversation', function (): void {
    config(['messaging.orphan_minutes' => 60]);
    $orphan = WebhookEventFactory::new()->create(['provider' => 'meta', 'orphan' => ['provider_message_id' => 'wamid.OLD', 'callback_id' => null, 'status' => 'sent', 'timestamp' => 1, 'error_code' => null], 'received_at' => now()->subMinutes(61)]);
    $young = WebhookEventFactory::new()->create(['provider' => 'meta', 'orphan' => ['provider_message_id' => 'wamid.YOUNG', 'callback_id' => null, 'status' => 'sent', 'timestamp' => 1, 'error_code' => null], 'received_at' => now()->subMinutes(59)]);
    $inbox = chatInbox(mine: false);

    expect(app(ReplayOrphanEvents::class)->handle())->toBe(0)
        ->and(count($inbox->statuses))->toBe(2)
        ->and($orphan->refresh()->processed_at)->not->toBeNull()
        ->and($young->refresh()->processed_at)->toBeNull();
});

/** The automatic pause with its thresholds: 5 % of at least 50 messages in the last hour; `$notices` sent by the companies. */
function pauseWith(ChatTraffic $chat, int $notices = 0): RecordingChatInbox
{
    test()->travelTo('2027-03-15 12:00:00');
    config(['whatsapp.enabled' => true, 'whatsapp.paused' => false, 'whatsapp.auto_pause' => ['failure_rate_percent' => 5, 'minimum_messages' => 50, 'window_minutes' => 60]]);

    foreach ($notices > 0 ? range(1, $notices) : [] as $ignored) {
        DeliveryEventFactory::new()->create(['delivery_id' => DeliveryFactory::new()->create()->id, 'status' => 'sent', 'occurred_at' => now()->subMinutes(30)]);
    }

    $inbox = new RecordingChatInbox(traffic: $chat);
    app()->instance(ChatInbox::class, $inbox);

    return $inbox;
}

it('counts the messages of the conversations towards the automatic pause: the number is the same', function (ChatTraffic $chat, int $notices, bool $pauses): void {
    $inbox = pauseWith($chat, $notices);

    expect(app(WatchFailures::class)->handle())->toBe($pauses)
        ->and(Pause::query()->count())->toBe($pauses ? 1 : 0)
        ->and($inbox->since?->format('c'))->toBe('2027-03-15T11:00:00+00:00');
})->with([
    '49 notices and 1 conversation message, 3 of it blocked' => [new ChatTraffic(1, 3), 49, true],
    '49 notices and no conversation message, 3 blocked' => [new ChatTraffic(0, 3), 49, false],
    '50 conversation messages, 3 blocked (6 %)' => [new ChatTraffic(50, 3), 0, true],
    '50 conversation messages, 2 blocked (4 %)' => [new ChatTraffic(50, 2), 0, false],
]);

it('forgets the conversation of the phone too, and keeps the opt-out of the conversation', function (): void {
    $inbox = chatInbox();
    chatOptOut();
    wroteToChatPhone(Tenant::factory()->create());
    Log::spy();

    expect(app(ForgetRecipient::class)->handle(CHAT_PHONE))->toBe(4)
        ->and($inbox->forgotten)->toBe([CHAT_PHONE])
        ->and(OptOut::query()->sole()->scope)->toBe('chat');
    Log::shouldHaveReceived('info')->with('messaging.recipient_forgotten', ['deleted' => 4])->once();
});

it('lifts the opt-out of a conversation that is gone with an ALTA, as well as the notices ones', function (): void {
    chatInbox(ChatReceipt::NotMine);
    Log::spy();
    chatOptOut();
    OptOutFactory::new()->createOne(['recipient_hash' => (new RecipientHash)->current(CHAT_PHONE)['hash']]);

    postMeta(chatText('ALTA'))->assertOk();

    expect(OptOut::query()->count())->toBe(0)
        ->and(WebhookEvent::query()->pluck('event_id')->all())->toBe(['message:wamid.CHAT1']);
    repliedOnce('opted_in');
    Log::shouldHaveReceived('info')->with('whatsapp.chat_reopened')->once();
});

it('logs a reopening only when there was a conversation opt-out to lift', function (): void {
    chatInbox(ChatReceipt::NotMine);
    Log::spy();

    postMeta(chatText('ALTA'));

    Log::shouldNotHaveReceived('info', ['whatsapp.chat_reopened']);
});

it('logs the close of a conversation once, however many STOPs it gets', function (): void {
    chatInbox(ChatReceipt::Stored);
    Log::spy();

    postMeta(chatText('STOP'));
    postMeta(chatText('STOP', 'wamid.CHAT2'));

    Log::shouldHaveReceived('info')->with('whatsapp.chat_closed')->once();
});
