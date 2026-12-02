<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Conversations\Actions\SendReply;
use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Enums\SendRefusal;
use App\Modules\Conversations\Exceptions\CannotSend;
use App\Modules\Conversations\Jobs\SendAutoReply;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Support\Outbox;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\ChatMediaFile;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\SendOutcome;
use App\Modules\Messaging\Support\FakeWhatsAppChat;
use Illuminate\Support\Facades\DB;

mutates(SendReply::class, Outbox::class);

function replyChat(): FakeWhatsAppChat
{
    $chat = new FakeWhatsAppChat;
    app()->instance(WhatsAppChat::class, $chat);

    return $chat;
}

/**
 * A chat that runs `$during` inside each text and file send, after the action asked Meta and before Meta answered.
 *
 * @param  Closure(string): void  $during  gets the callback id: our message's id
 */
function replyProbe(FakeWhatsAppChat $inner, Closure $during): void
{
    app()->instance(WhatsAppChat::class, new readonly class($inner, $during) implements WhatsAppChat
    {
        /** @param Closure(string): void $during */
        public function __construct(private FakeWhatsAppChat $inner, private Closure $during) {}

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
            ($this->during)($callbackId);

            return $this->inner->text($to, $body, $callbackId);
        }

        public function media(string $to, ChatMediaFile $file, string $callbackId, ?string $caption): SendOutcome
        {
            ($this->during)($callbackId);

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
    });
}

/**
 * A conversation the person wrote to an hour ago and nobody answered yet: its window is open.
 *
 * @param  array<model-property<Conversation>, mixed>  $attributes
 */
function answerable(array $attributes = []): Conversation
{
    return Conversation::factory()->create([
        'phone' => '+528186875767', 'last_inbound_at' => now()->subHour(), 'last_message_at' => now()->subHour(), 'awaiting_reply' => true, ...$attributes,
    ]);
}

it('answers the person with text, leaving the conversation answered', function (): void {
    $this->freezeSecond();
    $chat = replyChat();
    $chat->script(SendOutcome::accepted('wamid.REPLY', '528186875767'));
    $user = User::factory()->create();
    $conversation = answerable();

    $message = app(SendReply::class)->handle($conversation, 'Claro, ¿el martes a las 10?', $user->id);
    $conversation->refresh();

    expect($message->only(['direction', 'type', 'body', 'status', 'provider_message_id', 'sent_by_user_id', 'automatic', 'failure_cause']))->toBe([
        'direction' => MessageDirection::Outbound, 'type' => MessageType::Text, 'body' => 'Claro, ¿el martes a las 10?', 'status' => MessageStatus::Sent,
        'provider_message_id' => 'wamid.REPLY', 'sent_by_user_id' => $user->id, 'automatic' => false, 'failure_cause' => null,
    ])
        ->and($message->occurred_at->equalTo(now()))->toBeTrue()
        ->and($conversation->awaiting_reply)->toBeFalse()
        ->and($conversation->wa_id)->toBe('528186875767')
        ->and($conversation->last_message_at->equalTo(now()))->toBeTrue()
        ->and($conversation->last_template_at)->toBeNull()
        ->and($chat->sent())->toBe([['kind' => 'text', 'to' => '+528186875767', 'content' => 'Claro, ¿el martes a las 10?', 'callbackId' => $message->id]]);
});

it('refuses text once the window closed, even if the screen still offered it: nothing is written and nothing goes out', function (): void {
    $chat = replyChat();
    $conversation = answerable(['last_inbound_at' => now()->subHours(24)]);

    expect(fn () => app(SendReply::class)->handle($conversation, 'Hola', User::factory()->create()->id))
        ->toThrow(CannotSend::class, SendRefusal::WindowClosed->label());

    expect(ConversationMessage::query()->count())->toBe(0)
        ->and($conversation->refresh()->awaiting_reply)->toBeTrue()
        ->and($chat->sent())->toBe([]);
});

it('answers until the last second of the window', function (): void {
    $this->freezeSecond();
    $chat = replyChat();

    app(SendReply::class)->handle(answerable(['last_inbound_at' => now()->subHours(24)->addSecond()]), 'Hola', User::factory()->create()->id);

    expect($chat->sent())->toHaveCount(1);
});

it('refuses text to a closed conversation, to a phone that opted out and while WhatsApp is paused', function (Closure $refuse, SendRefusal $refusal): void {
    $chat = replyChat();
    $conversation = answerable();
    $refuse($chat, $conversation);

    expect(fn () => app(SendReply::class)->handle($conversation, 'Hola', User::factory()->create()->id))->toThrow(CannotSend::class, $refusal->label());
    expect(ConversationMessage::query()->count())->toBe(0)
        ->and($chat->sent())->toBe([]);
})->with([
    'closed' => [fn (FakeWhatsAppChat $chat, Conversation $conversation) => $conversation->forceFill(['closed_at' => now()])->save(), SendRefusal::Closed],
    'opted out' => [fn (FakeWhatsAppChat $chat) => $chat->optedOut = ['+528186875767'], SendRefusal::OptedOut],
    'paused' => [fn (FakeWhatsAppChat $chat) => $chat->available = false, SendRefusal::Unavailable],
]);

it('keeps why a reply failed, and leaves the person awaiting a reply', function (): void {
    $chat = replyChat();
    $chat->script(SendOutcome::failed(FailureCause::OutsideWindow));
    $conversation = answerable();

    $message = app(SendReply::class)->handle($conversation, 'Hola', User::factory()->create()->id);

    expect($message->status)->toBe(MessageStatus::Failed)
        ->and($message->failure_cause)->toBe(FailureCause::OutsideWindow)
        ->and($conversation->refresh()->awaiting_reply)->toBeTrue();
});

it('keeps the reply pending in the database before asking Meta, and asks outside any transaction', function (): void {
    $seen = [];
    $level = DB::transactionLevel();
    replyProbe(new FakeWhatsAppChat, function (string $callbackId) use (&$seen): void {
        $seen = [DB::transactionLevel(), ConversationMessage::query()->find($callbackId)?->status];
    });

    app(SendReply::class)->handle(answerable(), 'Hola', User::factory()->create()->id);

    expect($seen)->toBe([$level, MessageStatus::Pending]);
});

it('leaves the conversation awaiting a reply when the person wrote again while the reply was on its way', function (): void {
    $this->freezeSecond();
    $inner = new FakeWhatsAppChat;
    replyProbe($inner, function (): void {
        Conversation::query()->update(['last_inbound_at' => now()->addSecond(), 'awaiting_reply' => true]);
    });
    $conversation = answerable();

    app(SendReply::class)->handle($conversation, 'Hola', User::factory()->create()->id);

    expect($conversation->refresh()->awaiting_reply)->toBeTrue();
});

it('leaves a reply that broke on its way failed, never pending', function (): void {
    replyProbe(new FakeWhatsAppChat, fn () => throw new RuntimeException('Connection reset.'));

    expect(fn () => app(SendReply::class)->handle(answerable(), 'Hola', User::factory()->create()->id))->toThrow(RuntimeException::class, 'Connection reset.');
    expect(ConversationMessage::query()->sole()->only(['status', 'failure_cause']))->toBe(['status' => MessageStatus::Failed, 'failure_cause' => FailureCause::UnknownError]);
});

it('leaves the conversation awaiting a reply after an automatic answer went out', function (): void {
    replyChat();
    $conversation = answerable();
    $automatic = ConversationMessage::factory()->for($conversation)->create([
        'direction' => MessageDirection::Outbound, 'type' => MessageType::Text, 'body' => 'Dinos qué día y hora te acomodan.', 'status' => MessageStatus::Pending, 'automatic' => true,
    ]);

    (new SendAutoReply($automatic->id))->handle(app(WhatsAppChat::class), app(Outbox::class));

    expect($automatic->refresh()->status)->toBe(MessageStatus::Sent)
        ->and($conversation->refresh()->awaiting_reply)->toBeTrue();
});
