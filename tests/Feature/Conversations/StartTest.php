<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Conversations\Actions\ResumeConversation;
use App\Modules\Conversations\Actions\StartConversation;
use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Enums\SendKind;
use App\Modules\Conversations\Enums\SendRefusal;
use App\Modules\Conversations\Exceptions\CannotSend;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Support\Outbox;
use App\Modules\Conversations\Support\SendRules;
use App\Modules\Demos\Contracts\DemoLeads;
use App\Modules\Demos\Enums\DemoStatus;
use App\Modules\Demos\Models\DemoRequest;
use App\Modules\Demos\Support\DemoLeadRegistry;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\ChatMediaFile;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\SendOutcome;
use App\Modules\Messaging\Support\FakeWhatsAppChat;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

mutates(DemoLeadRegistry::class, SendRules::class, StartConversation::class, ResumeConversation::class, Outbox::class);

it('reads the phone, the owner and the status of a demo request, for a conversation to start from it', function (): void {
    $owner = User::factory()->create();
    $request = DemoRequest::factory()->create(['whatsapp' => '+14155550123', 'company' => 'Acme', 'tenant_id' => null]);
    $request->forceFill(['owner_user_id' => $owner->id, 'status' => DemoStatus::Contacted])->save();
    $unowned = DemoRequest::factory()->create();

    $lead = app(DemoLeads::class)->find($request->id);

    expect($lead?->whatsapp)->toBe('+14155550123')
        ->and($lead?->ownerUserId)->toBe($owner->id)
        ->and($lead?->statusLabel)->toBe('Contactada')
        ->and(app(DemoLeads::class)->find($unowned->id)?->ownerUserId)->toBeNull();
});

function startChat(): FakeWhatsAppChat
{
    $chat = new FakeWhatsAppChat;
    app()->instance(WhatsAppChat::class, $chat);

    return $chat;
}

/**
 * A conversation whose first template went out four days ago and that the person never answered: one that may resume.
 *
 * @param  array<model-property<Conversation>, mixed>  $attributes
 */
function quietConversation(array $attributes = []): Conversation
{
    return Conversation::factory()->create(['phone' => '+528186875767', 'last_template_at' => now()->subDays(4), 'last_message_at' => now()->subDays(4), ...$attributes]);
}

it('lets a quiet conversation resume, and text go out only inside the window', function (): void {
    startChat();
    $rules = app(SendRules::class);
    $answered = quietConversation(['last_inbound_at' => now()->subHours(23)]);
    $quiet = Conversation::factory()->create(['last_template_at' => now()->subDays(4), 'last_inbound_at' => now()->subHours(24)]);

    expect($rules->refusal($quiet, SendKind::Resume))->toBeNull()
        ->and($rules->refusal($quiet, SendKind::Start))->toBeNull()
        ->and($rules->refusal($quiet, SendKind::Text))->toBe(SendRefusal::WindowClosed)
        ->and($rules->refusal($quiet, SendKind::Attachment))->toBe(SendRefusal::WindowClosed)
        ->and($rules->refusal($answered, SendKind::Text))->toBeNull()
        ->and($rules->refusal($answered, SendKind::Attachment))->toBeNull();
});

it('refuses everything while WhatsApp is paused, to a closed conversation and to a phone that opted out', function (SendKind $kind): void {
    $chat = startChat();
    $rules = app(SendRules::class);
    $open = ['last_inbound_at' => now()->subHour()];

    $chat->available = false;
    expect($rules->refusal(quietConversation($open), $kind))->toBe(SendRefusal::Unavailable);

    $chat->available = true;
    expect($rules->refusal(Conversation::factory()->create(['closed_at' => now(), ...$open]), $kind))->toBe(SendRefusal::Closed);

    $chat->optedOut = ['+528186875767'];
    expect($rules->refusal(Conversation::query()->where('phone', '+528186875767')->sole(), $kind))->toBe(SendRefusal::OptedOut);
})->with([SendKind::Start, SendKind::Resume, SendKind::Text, SendKind::Attachment]);

it('refuses a template Meta has not approved yet', function (SendKind $kind, string $template): void {
    $chat = startChat();
    $chat->disabledTemplates = [$template];

    expect(app(SendRules::class)->refusal(quietConversation(), $kind))->toBe(SendRefusal::TemplatePending)
        ->and(app(SendRules::class)->refusal(quietConversation(['phone' => '+528186875768']), SendKind::Text))->toBe(SendRefusal::WindowClosed);
})->with([
    'first template' => [SendKind::Start, 'demo_followup_v1'],
    'resume' => [SendKind::Resume, 'demo_resume_v1'],
]);

it('resumes only 72 hours after the last template', function (): void {
    startChat();
    $rules = app(SendRules::class);

    expect($rules->refusal(quietConversation(['last_template_at' => now()->subHours(72)->addMinute()]), SendKind::Resume))->toBe(SendRefusal::ResumeTooSoon)
        ->and($rules->refusal(quietConversation(['phone' => '+528186875768', 'last_template_at' => now()->subHours(72)]), SendKind::Resume))->toBeNull();
});

it('does not resume while the person can still be answered with text', function (): void {
    startChat();

    expect(app(SendRules::class)->refusal(quietConversation(['last_inbound_at' => now()->subHours(23)]), SendKind::Resume))->toBe(SendRefusal::ResumeTooSoon);
});

it('resumes at most twice without an answer', function (): void {
    startChat();
    $rules = app(SendRules::class);

    expect($rules->refusal(quietConversation(['unanswered_templates' => 1]), SendKind::Resume))->toBeNull()
        ->and($rules->refusal(quietConversation(['phone' => '+528186875768', 'unanswered_templates' => 2]), SendKind::Resume))->toBe(SendRefusal::ResumeExhausted);
});

it('says why a demo request cannot start a conversation yet', function (): void {
    $chat = startChat();
    $rules = app(SendRules::class);
    $lead = app(DemoLeads::class)->find(DemoRequest::factory()->create(['whatsapp' => '+528186875767'])->id) ?? throw new RuntimeException('No lead.');

    expect($rules->refusalToStart($lead))->toBeNull();

    $chat->disabledTemplates = ['demo_followup_v1'];
    expect($rules->refusalToStart($lead))->toBe(SendRefusal::TemplatePending);

    $chat->optedOut = ['+528186875767'];
    expect($rules->refusalToStart($lead))->toBe(SendRefusal::OptedOut);

    $chat->available = false;
    expect($rules->refusalToStart($lead))->toBe(SendRefusal::Unavailable);
});

it('explains every refusal in Spanish', function (): void {
    expect(array_map(fn (SendRefusal $refusal): string => $refusal->label(), SendRefusal::cases()))->each->toMatch('/^[A-ZÁÉÍÓÚ¿].+\.$/u')
        ->and(array_unique(array_map(fn (SendRefusal $refusal): string => $refusal->label(), SendRefusal::cases())))->toHaveCount(7);
});

/**
 * A chat that runs `$during` inside each template send, after the action asked Meta and before Meta answered.
 *
 * @param  Closure(string): void  $during  gets the callback id: our message's id
 */
function probingChat(FakeWhatsAppChat $inner, Closure $during): WhatsAppChat
{
    $chat = new readonly class($inner, $during) implements WhatsAppChat
    {
        /** @param Closure(string): void $during */
        public function __construct(private FakeWhatsAppChat $inner, private Closure $during) {}

        public function enabled(): bool
        {
            return $this->inner->enabled();
        }

        public function available(): bool
        {
            return $this->inner->available();
        }

        public function optedOut(string $e164): bool
        {
            return $this->inner->optedOut($e164);
        }

        public function templateEnabled(string $key): bool
        {
            return $this->inner->templateEnabled($key);
        }

        public function template(string $to, string $key, array $parameters, string $callbackId): SendOutcome
        {
            ($this->during)($callbackId);

            return $this->inner->template($to, $key, $parameters, $callbackId);
        }

        public function text(string $to, string $body, string $callbackId): SendOutcome
        {
            return $this->inner->text($to, $body, $callbackId);
        }

        public function media(string $to, ChatMediaFile $file, string $callbackId, ?string $caption): SendOutcome
        {
            return $this->inner->media($to, $file, $callbackId, $caption);
        }

        public function markRead(string $providerMessageId): void
        {
            $this->inner->markRead($providerMessageId);
        }

        public function download(string $mediaId, string $toPath, int $maxBytes): ?ChatMediaFile
        {
            return $this->inner->download($mediaId, $toPath, $maxBytes);
        }
    };
    app()->instance(WhatsAppChat::class, $chat);

    return $chat;
}

function demoLead(string $phone = '+14155550123', string $name = 'Laura Pérez', string $company = 'Acme'): DemoRequest
{
    return DemoRequest::factory()->create(['whatsapp' => $phone, 'name' => $name, 'company' => $company]);
}

it('opens a conversation from a demo request with the first template, and keeps how Meta reads the phone', function (): void {
    $this->freezeSecond();
    $chat = startChat();
    $chat->script(SendOutcome::accepted('wamid.START', '14155550123'));
    $user = User::factory()->create();
    $request = demoLead();

    $conversation = app(StartConversation::class)->handle($request->id, $user->id);
    $message = $conversation->messages()->sole();

    expect($conversation->only(['demo_request_id', 'contact_name', 'company', 'phone', 'wa_id', 'unanswered_templates', 'awaiting_reply']))->toBe([
        'demo_request_id' => $request->id, 'contact_name' => 'Laura Pérez', 'company' => 'Acme', 'phone' => '+14155550123',
        'wa_id' => '14155550123', 'unanswered_templates' => 0, 'awaiting_reply' => false,
    ])
        ->and($conversation->last_template_at?->equalTo(now()))->toBeTrue()
        ->and($conversation->last_message_at->equalTo(now()))->toBeTrue()
        ->and($message->only(['direction', 'type', 'template', 'status', 'provider_message_id', 'sent_by_user_id', 'automatic']))->toBe([
            'direction' => MessageDirection::Outbound, 'type' => MessageType::Template, 'template' => 'demo_followup_v1',
            'status' => MessageStatus::Sent, 'provider_message_id' => 'wamid.START', 'sent_by_user_id' => $user->id, 'automatic' => false,
        ])
        ->and($chat->sent())->toBe([['kind' => 'template', 'to' => '+14155550123', 'content' => 'demo_followup_v1', 'callbackId' => $message->id, 'parameters' => ['Laura Pérez', 'Acme']]]);

    $entry = AuditEntry::query()->where('event', 'conversation.started')->sole();

    expect($entry->subject_id)->toBe($conversation->id)
        ->and($entry->metadata)->toBe(['demo_request_id' => $request->id]);
});

it('keeps the conversation and its pending template in the database before asking Meta, and asks outside any transaction', function (): void {
    $inner = new FakeWhatsAppChat;
    $seen = [];
    $level = DB::transactionLevel();
    probingChat($inner, function (string $callbackId) use (&$seen): void {
        $seen = [DB::transactionLevel(), ConversationMessage::query()->find($callbackId)?->status];
    });

    app(StartConversation::class)->handle(demoLead()->id, User::factory()->create()->id);

    expect($seen)->toBe([$level, MessageStatus::Pending]);
});

it('sends one first template when two people start the same conversation at once', function (): void {
    $inner = new FakeWhatsAppChat;
    $request = demoLead();
    $other = User::factory()->create();
    $second = null;
    probingChat($inner, function () use (&$second, $request, $other): void {
        $second ??= app(StartConversation::class)->handle($request->id, $other->id);
    });

    $first = app(StartConversation::class)->handle($request->id, User::factory()->create()->id);

    expect(Conversation::query()->count())->toBe(1)
        ->and($second?->id)->toBe($first->id)
        ->and($inner->sent())->toHaveCount(1)
        ->and(ConversationMessage::query()->count())->toBe(1)
        ->and(AuditEntry::query()->where('event', 'conversation.started')->count())->toBe(1);
});

it('opens the same conversation from another request with the same phone, showing that request, without a second first template', function (MessageStatus $status): void {
    $chat = startChat();
    $conversation = Conversation::factory()->create(['phone' => '+14155550123', 'last_message_at' => now()->subDay()]);
    ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Outbound, 'status' => MessageStatus::Failed]);
    ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Outbound, 'status' => $status]);
    $request = demoLead(name: 'Ana Ruiz', company: 'Globex');

    $opened = app(StartConversation::class)->handle($request->id, User::factory()->create()->id);

    expect($opened->id)->toBe($conversation->id)
        ->and($opened->only(['demo_request_id', 'contact_name', 'company']))->toBe(['demo_request_id' => $request->id, 'contact_name' => 'Ana Ruiz', 'company' => 'Globex'])
        ->and($chat->sent())->toBe([])
        ->and($opened->messages()->count())->toBe(2);
})->with([MessageStatus::Pending, MessageStatus::Sent, MessageStatus::Read]);

it('sends the first template again when every send before failed', function (): void {
    $this->freezeSecond();
    $chat = startChat();
    $conversation = Conversation::factory()->create(['phone' => '+14155550123', 'wa_id' => '14155550123', 'last_message_at' => now()->subDay()]);
    ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Outbound, 'status' => MessageStatus::Failed]);
    ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Inbound, 'status' => MessageStatus::Delivered]);

    $opened = app(StartConversation::class)->handle(demoLead()->id, User::factory()->create()->id);

    expect($chat->sent())->toHaveCount(1)
        ->and($opened->last_template_at?->equalTo(now()))->toBeTrue()
        ->and($opened->wa_id)->toBe('14155550123');
});

it('keeps why the first template failed, and the conversation, to retry it', function (): void {
    $chat = startChat();
    $chat->script(SendOutcome::failed(FailureCause::NoWhatsappAccount));

    $conversation = app(StartConversation::class)->handle(demoLead()->id, User::factory()->create()->id);
    $message = $conversation->messages()->sole();

    expect($message->status)->toBe(MessageStatus::Failed)
        ->and($message->failure_cause)->toBe(FailureCause::NoWhatsappAccount)
        ->and($conversation->wa_id)->toBeNull();
});

it('starts nothing the rules refuse: no conversation, no message, nothing sent', function (Closure $refuse, SendRefusal $refusal): void {
    $chat = startChat();
    $refuse($chat);
    $request = demoLead();

    expect(fn () => app(StartConversation::class)->handle($request->id, User::factory()->create()->id))
        ->toThrow(CannotSend::class, $refusal->label());

    expect(Conversation::query()->count())->toBe(0)
        ->and(ConversationMessage::query()->count())->toBe(0)
        ->and(AuditEntry::query()->where('event', 'conversation.started')->count())->toBe(0)
        ->and($chat->sent())->toBe([]);
})->with([
    'paused' => [fn (FakeWhatsAppChat $chat) => $chat->available = false, SendRefusal::Unavailable],
    'opted out' => [fn (FakeWhatsAppChat $chat) => $chat->optedOut = ['+14155550123'], SendRefusal::OptedOut],
    'template in review' => [fn (FakeWhatsAppChat $chat) => $chat->disabledTemplates = ['demo_followup_v1'], SendRefusal::TemplatePending],
]);

it('opens a conversation whose first template is out even while nothing may go out', function (): void {
    $chat = startChat();
    $chat->available = false;
    $conversation = Conversation::factory()->create(['phone' => '+14155550123', 'closed_at' => now()]);
    ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Outbound, 'status' => MessageStatus::Delivered]);
    $request = demoLead();

    expect(app(StartConversation::class)->handle($request->id, User::factory()->create()->id)->demo_request_id)->toBe($request->id);
});

it('starts nothing from a demo request that does not exist', function (string $id): void {
    $chat = startChat();

    expect(fn () => app(StartConversation::class)->handle($id, User::factory()->create()->id))->toThrow(ModelNotFoundException::class);
    expect(Conversation::query()->count())->toBe(0)
        ->and($chat->sent())->toBe([]);
})->with(['2b0f1c9e-4c8d-4a5e-9f3a-1d2e3f4a5b6c', 'not-a-uuid']);

it('resumes a quiet conversation with its template, counting the resume and restarting the 72 hours', function (): void {
    $this->freezeSecond();
    $chat = startChat();
    $chat->script(SendOutcome::accepted('wamid.RESUME', '528186875767'));
    $user = User::factory()->create();
    $conversation = quietConversation(['contact_name' => 'Laura Pérez', 'company' => 'Acme']);

    $message = app(ResumeConversation::class)->handle($conversation, $user->id);
    $conversation->refresh();

    expect($message->only(['direction', 'type', 'template', 'status', 'provider_message_id', 'sent_by_user_id']))->toBe([
        'direction' => MessageDirection::Outbound, 'type' => MessageType::Template, 'template' => 'demo_resume_v1',
        'status' => MessageStatus::Sent, 'provider_message_id' => 'wamid.RESUME', 'sent_by_user_id' => $user->id,
    ])
        ->and($conversation->unanswered_templates)->toBe(1)
        ->and($conversation->last_template_at?->equalTo(now()))->toBeTrue()
        ->and($conversation->last_message_at->equalTo(now()))->toBeTrue()
        ->and($conversation->wa_id)->toBe('528186875767')
        ->and($chat->sent())->toBe([['kind' => 'template', 'to' => '+528186875767', 'content' => 'demo_resume_v1', 'callbackId' => $message->id, 'parameters' => ['Laura Pérez', 'Acme']]]);
});

it('resumes twice at most, 72 hours apart', function (): void {
    $this->freezeSecond();
    $chat = startChat();
    $conversation = quietConversation();
    $resume = fn () => app(ResumeConversation::class)->handle($conversation, User::factory()->create()->id);

    $resume();
    $this->travel(71)->hours();
    $this->travel(59)->minutes();
    expect($resume)->toThrow(CannotSend::class, SendRefusal::ResumeTooSoon->label());

    $this->travel(1)->minute();
    $resume();
    $this->travel(4)->days();
    expect($resume)->toThrow(CannotSend::class, SendRefusal::ResumeExhausted->label())
        ->and($chat->sent())->toHaveCount(2)
        ->and($conversation->messages()->count())->toBe(2);
});

it('keeps the resume pending in the database before asking Meta, and asks outside any transaction', function (): void {
    $inner = new FakeWhatsAppChat;
    $seen = [];
    $level = DB::transactionLevel();
    probingChat($inner, function (string $callbackId) use (&$seen): void {
        $seen = [DB::transactionLevel(), ConversationMessage::query()->find($callbackId)?->status, Conversation::query()->sole()->unanswered_templates];
    });

    app(ResumeConversation::class)->handle(quietConversation(), User::factory()->create()->id);

    expect($seen)->toBe([$level, MessageStatus::Pending, 1]);
});

it('resumes once when two people resume at once', function (): void {
    $inner = new FakeWhatsAppChat;
    $conversation = quietConversation();
    $refused = 0;
    probingChat($inner, function () use (&$refused, $conversation): void {
        $refused++;
        expect(fn () => app(ResumeConversation::class)->handle($conversation, User::factory()->create()->id))->toThrow(CannotSend::class, SendRefusal::ResumeTooSoon->label());
    });

    app(ResumeConversation::class)->handle($conversation, User::factory()->create()->id);

    expect($refused)->toBe(1)
        ->and($inner->sent())->toHaveCount(1);
});

it('resumes nothing the rules refuse, and writes nothing', function (): void {
    $chat = startChat();
    $chat->disabledTemplates = ['demo_resume_v1'];
    $conversation = quietConversation();

    expect(fn () => app(ResumeConversation::class)->handle($conversation, User::factory()->create()->id))->toThrow(CannotSend::class, SendRefusal::TemplatePending->label());
    expect($conversation->messages()->count())->toBe(0)
        ->and($conversation->refresh()->unanswered_templates)->toBe(0)
        ->and($chat->sent())->toBe([]);
});

it('logs every start, relink, resume and send by its ids, never the phone, the person or the message ids of Meta', function (): void {
    $lines = [];
    Log::listen(function (MessageLogged $entry) use (&$lines): void {
        $lines[] = $entry->message.' '.json_encode($entry->context, JSON_UNESCAPED_UNICODE);
    });
    $chat = startChat();
    $chat->script(SendOutcome::accepted('wamid.START', '14155550123'), SendOutcome::failed(FailureCause::OutsideWindow));
    $conversation = app(StartConversation::class)->handle(demoLead()->id, User::factory()->create()->id);
    app(StartConversation::class)->handle(demoLead(name: 'Ana Ruiz', company: 'Globex')->id, User::factory()->create()->id);
    $this->travel(4)->days();
    app(ResumeConversation::class)->handle($conversation, User::factory()->create()->id);
    $logged = implode("\n", $lines);

    expect($logged)->toContain('conversation.started', 'conversation.relinked', 'conversation.resumed', 'conversation.template_sent', 'conversation.template_failed')
        ->and($logged)->not->toContain('4155550123')
        ->and($logged)->not->toContain('Laura')
        ->and($logged)->not->toContain('Ana Ruiz')
        ->and($logged)->not->toContain('Acme')
        ->and($logged)->not->toContain('wamid');
});

it('leaves a template whose send broke failed, never pending, so it can be retried by hand', function (): void {
    $inner = new FakeWhatsAppChat;
    probingChat($inner, fn () => throw new RuntimeException('Connection reset.'));

    expect(fn () => app(StartConversation::class)->handle(demoLead()->id, User::factory()->create()->id))->toThrow(RuntimeException::class, 'Connection reset.');

    $message = ConversationMessage::query()->sole();

    expect($message->status)->toBe(MessageStatus::Failed)
        ->and($message->failure_cause)->toBe(FailureCause::UnknownError);
});

it('never sends the first template again after a send whose outcome is uncertain: a person retries it', function (FailureCause $cause): void {
    $chat = startChat();
    $chat->script(SendOutcome::failed($cause));
    $first = demoLead();

    app(StartConversation::class)->handle($first->id, User::factory()->create()->id);
    app(StartConversation::class)->handle($first->id, User::factory()->create()->id);

    expect($chat->sent())->toHaveCount(1)
        ->and(ConversationMessage::query()->sole()->outcomeUncertain())->toBeTrue();
})->with([FailureCause::TimedOut, FailureCause::ServerError, FailureCause::UnknownError]);

it('never sends the first template again after a send that broke', function (): void {
    $inner = new FakeWhatsAppChat;
    $broken = false;
    probingChat($inner, function () use (&$broken): void {
        if (! $broken) {
            $broken = true;

            throw new RuntimeException('Connection reset.');
        }
    });
    $request = demoLead();

    expect(fn () => app(StartConversation::class)->handle($request->id, User::factory()->create()->id))->toThrow(RuntimeException::class);
    app(StartConversation::class)->handle($request->id, User::factory()->create()->id);

    expect($inner->sent())->toBe([])
        ->and(ConversationMessage::query()->count())->toBe(1);
});

it('knows a definite failure from an uncertain one', function (): void {
    $failed = fn (?FailureCause $cause): ConversationMessage => ConversationMessage::factory()->make(['status' => MessageStatus::Failed, 'failure_cause' => $cause]);

    expect($failed(FailureCause::NoWhatsappAccount)->outcomeUncertain())->toBeFalse()
        ->and($failed(null)->outcomeUncertain())->toBeFalse()
        ->and($failed(FailureCause::TimedOut)->outcomeUncertain())->toBeTrue()
        ->and(ConversationMessage::factory()->make(['status' => MessageStatus::Sent])->outcomeUncertain())->toBeFalse();
});

it('logs the relink only once it committed', function (): void {
    startChat();
    $conversation = Conversation::factory()->create(['phone' => '+14155550123']);
    ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Outbound, 'status' => MessageStatus::Sent]);
    $levels = [];
    Log::listen(function (MessageLogged $entry) use (&$levels): void {
        if ($entry->message === 'conversation.relinked') {
            $levels[] = DB::transactionLevel();
        }
    });
    $level = DB::transactionLevel();

    app(StartConversation::class)->handle(demoLead()->id, User::factory()->create()->id);

    expect($levels)->toBe([$level]);
});
