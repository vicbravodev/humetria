<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Conversations\Actions\ApplyMessageStatus;
use App\Modules\Conversations\Actions\OpenConversation;
use App\Modules\Conversations\Actions\ReadConversation;
use App\Modules\Conversations\Actions\RetryMessage;
use App\Modules\Conversations\Actions\SendAttachment;
use App\Modules\Conversations\Actions\SendReply;
use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Enums\SendRefusal;
use App\Modules\Conversations\Exceptions\AttachmentRefused;
use App\Modules\Conversations\Exceptions\CannotSend;
use App\Modules\Conversations\Jobs\SendAutoReply;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Support\AttachmentRules;
use App\Modules\Conversations\Support\Outbox;
use App\Modules\Conversations\Support\SendRules;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\ChatMediaFile;
use App\Modules\Messaging\Data\ChatStatus;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\SendOutcome;
use App\Modules\Messaging\Support\FakeWhatsAppChat;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

mutates(ApplyMessageStatus::class, ReadConversation::class, OpenConversation::class, SendReply::class, SendAttachment::class, AttachmentRules::class, RetryMessage::class, Outbox::class, SendRules::class);

function replyChat(): FakeWhatsAppChat
{
    $chat = new FakeWhatsAppChat;
    app()->instance(WhatsAppChat::class, $chat);

    return $chat;
}

/**
 * A chat that runs `$during` inside each text and file send, after the action asked Meta and before Meta answered.
 *
 * @param  Closure(string, ?ChatMediaFile): void  $during  gets the callback id (our message's id) and the file sent, if any
 */
function replyProbe(FakeWhatsAppChat $inner, Closure $during): void
{
    app()->instance(WhatsAppChat::class, new readonly class($inner, $during) implements WhatsAppChat
    {
        /** @param Closure(string, ?ChatMediaFile): void $during */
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
            ($this->during)($callbackId, null);

            return $this->inner->template($to, $key, $parameters, $callbackId);
        }

        public function text(string $to, string $body, string $callbackId): SendOutcome
        {
            ($this->during)($callbackId, null);

            return $this->inner->text($to, $body, $callbackId);
        }

        public function media(string $to, ChatMediaFile $file, string $callbackId, ?string $caption): SendOutcome
        {
            ($this->during)($callbackId, $file);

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

/** @param  array<string, string>  $entries */
function zipped(array $entries): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);

    foreach ($entries as $name => $contents) {
        $zip->addFromString($name, $contents);
    }

    $zip->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    return $bytes;
}

/** The first bytes of each kind of file, as its content says it (the name proves nothing). */
function fileHeader(string $kind): string
{
    $office = fn (string $part): string => zipped(['[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"></Types>', $part => '<x/>']);

    return match ($kind) {
        'jpeg' => "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00",
        'png' => "\x89PNG\r\n\x1a\n\x00\x00\x00\x0DIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x02\x00\x00\x00\x90wS\xDE",
        'pdf' => "%PDF-1.4\n%",
        'docx' => $office('word/document.xml'),
        'xlsx' => $office('xl/workbook.xml'),
        'pptx' => $office('ppt/presentation.xml'),
        'ole' => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 600),
        'txt' => "Hola, ¿qué tal?\nAquí va la cotización.\n",
        'mp4' => "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\0", 40),
        '3gp' => "\x00\x00\x00\x14ftyp3gp4\x00\x00\x00\x003gp4".str_repeat("\0", 40),
        'm4a' => "\x00\x00\x00\x20ftypM4A \x00\x00\x00\x00M4A mp42isom\x00\x00\x00\x00".str_repeat("\0", 40),
        'aac' => "\xFF\xF1\x50\x80\x02\x1F\xFC".str_repeat("\0", 40),
        'amr' => "#!AMR\n".str_repeat("\0", 40),
        'mp3' => "\xFF\xFB\x90\x64".str_repeat("\0", 400),
        'ogg' => "OggS\x00\x02".str_repeat("\0", 20)."\x01\x13OpusHead\x01\x02".str_repeat("\0", 40),
        'webp' => "RIFF\x24\x00\x00\x00WEBPVP8 ".str_repeat("\0", 40),
        'gif' => 'GIF89a'.str_repeat("\0", 20),
        'html' => '<!DOCTYPE html><html><body>Hola</body></html>',
        'csv' => "a,b,c\n1,2,3\n4,5,6\n",
        'zip' => zipped(['a.txt' => 'hola']),
        default => throw new InvalidArgumentException($kind),
    };
}

/** A local temporary file, as the console's upload leaves it: `bytes` padded to `size`. */
function chatUpload(string $bytes, string $name, ?int $size = null): ChatMediaFile
{
    $bytes = $size === null ? $bytes : str_pad($bytes, $size, "\0");
    $path = (string) tempnam(sys_get_temp_dir(), 'upload-test');
    file_put_contents($path, $bytes);
    $GLOBALS['chatUploads'][] = $path;

    return new ChatMediaFile($path, 'application/octet-stream', $name, strlen($bytes));
}

beforeEach(function (): void {
    Storage::fake(config()->string('filesystems.conversation_files'));
});

afterEach(function (): void {
    foreach ($GLOBALS['chatUploads'] ?? [] as $path) {
        @unlink($path);
    }

    $GLOBALS['chatUploads'] = [];
});

it('sends a file to the person: kept on the private disk, uploaded from a temporary copy that does not stay', function (): void {
    $this->freezeSecond();
    $inner = new FakeWhatsAppChat;
    $inner->script(SendOutcome::accepted('wamid.FILE'));
    $sent = [];
    replyProbe($inner, function (string $callbackId, ?ChatMediaFile $file) use (&$sent): void {
        $sent = [$file?->mime, $file?->name, $file?->size, $file === null ? null : file_get_contents($file->path), $file?->path];
    });
    $user = User::factory()->create();
    $conversation = answerable();
    $pdf = fileHeader('pdf').'cotización';

    $message = app(SendAttachment::class)->handle($conversation, chatUpload($pdf, 'cotizacion.pdf'), 'Te mando la cotización', $user->id);
    $disk = Storage::disk(config()->string('filesystems.conversation_files'));

    expect($message->only(['direction', 'type', 'body', 'status', 'provider_message_id', 'sent_by_user_id', 'file_disk', 'file_name', 'file_mime', 'file_size']))->toBe([
        'direction' => MessageDirection::Outbound, 'type' => MessageType::Document, 'body' => 'Te mando la cotización', 'status' => MessageStatus::Sent,
        'provider_message_id' => 'wamid.FILE', 'sent_by_user_id' => $user->id, 'file_disk' => config()->string('filesystems.conversation_files'),
        'file_name' => 'cotizacion.pdf', 'file_mime' => 'application/pdf', 'file_size' => strlen($pdf),
    ])
        ->and($message->file_path)->toStartWith($conversation->id.'/')
        ->and($disk->get($message->file_path ?? ''))->toBe($pdf)
        ->and(array_slice($sent, 0, 4))->toBe(['application/pdf', 'cotizacion.pdf', strlen($pdf), $pdf])
        ->and(is_file((string) $sent[4]))->toBeFalse()
        ->and($inner->sent())->toBe([['kind' => 'media', 'to' => '+528186875767', 'content' => 'cotizacion.pdf', 'callbackId' => $message->id, 'caption' => 'Te mando la cotización']])
        ->and($conversation->refresh()->awaiting_reply)->toBeFalse()
        ->and($conversation->last_message_at->equalTo(now()))->toBeTrue();
});

it('sends each type WhatsApp takes, as its content says, with the type Meta knows it by', function (string $kind, string $name, string $mime, MessageType $type): void {
    $chat = replyChat();

    $message = app(SendAttachment::class)->handle(answerable(), chatUpload(fileHeader($kind), $name), null, User::factory()->create()->id);

    expect($message->only(['type', 'file_mime', 'status']))->toBe(['type' => $type, 'file_mime' => $mime, 'status' => MessageStatus::Sent])
        ->and($chat->sent())->toHaveCount(1);
})->with([
    'JPEG' => ['jpeg', 'foto.jpg', 'image/jpeg', MessageType::Image],
    'PNG named as a PDF' => ['png', 'captura.pdf', 'image/png', MessageType::Image],
    'PDF' => ['pdf', 'cotizacion.pdf', 'application/pdf', MessageType::Document],
    'DOCX' => ['docx', 'propuesta.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', MessageType::Document],
    'XLSX' => ['xlsx', 'precios.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', MessageType::Document],
    'PPTX' => ['pptx', 'demo.pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', MessageType::Document],
    'DOC' => ['ole', 'propuesta.DOC', 'application/msword', MessageType::Document],
    'XLS' => ['ole', 'precios.xls', 'application/vnd.ms-excel', MessageType::Document],
    'PPT' => ['ole', 'demo.ppt', 'application/vnd.ms-powerpoint', MessageType::Document],
    'TXT' => ['txt', 'notas.txt', 'text/plain', MessageType::Document],
    'MP4' => ['mp4', 'recorrido.mp4', 'video/mp4', MessageType::Video],
    '3GP' => ['3gp', 'recorrido.3gp', 'video/3gpp', MessageType::Video],
    'AAC' => ['aac', 'nota.aac', 'audio/aac', MessageType::Audio],
    'AMR' => ['amr', 'nota.amr', 'audio/amr', MessageType::Audio],
    'MP3' => ['mp3', 'nota.mp3', 'audio/mpeg', MessageType::Audio],
    'M4A' => ['m4a', 'nota.m4a', 'audio/mp4', MessageType::Audio],
    'OGG' => ['ogg', 'nota.ogg', 'audio/ogg', MessageType::Audio],
]);

it('refuses a type WhatsApp does not take from the console, whatever its name says: nothing is kept nor sent', function (string $kind, string $name): void {
    $chat = replyChat();
    $conversation = answerable();

    expect(fn () => app(SendAttachment::class)->handle($conversation, chatUpload(fileHeader($kind), $name), null, User::factory()->create()->id))
        ->toThrow(AttachmentRefused::class, 'No se puede enviar ese tipo de archivo. Envía una imagen JPG o PNG; un PDF, Word, Excel, PowerPoint o TXT; un video MP4 o 3GP; o un audio AAC, AMR, MP3, M4A u OGG.');

    expect(ConversationMessage::query()->count())->toBe(0)
        ->and(Storage::disk(config()->string('filesystems.conversation_files'))->allFiles())->toBe([])
        ->and($chat->sent())->toBe([]);
})->with([
    'WebP' => ['webp', 'foto.webp'],
    'GIF' => ['gif', 'foto.gif'],
    'HTML named as a PDF' => ['html', 'cotizacion.pdf'],
    'CSV' => ['csv', 'precios.csv'],
    'ZIP named as a DOCX' => ['zip', 'propuesta.docx'],
    'Office container that is not a document' => ['ole', 'instalador.msi'],
]);

it('refuses a file that is no longer there', function (): void {
    replyChat();

    expect(fn () => app(SendAttachment::class)->handle(answerable(), new ChatMediaFile('/nonexistent/upload', 'application/pdf', 'cotizacion.pdf', 10), null, User::factory()->create()->id))
        ->toThrow(AttachmentRefused::class);
});

it('takes images up to 5 MB and other files up to 16 MB, exactly', function (): void {
    $chat = replyChat();
    $conversation = answerable();
    $send = fn (string $kind, string $name, int $size) => app(SendAttachment::class)->handle($conversation, chatUpload(fileHeader($kind), $name, $size), null, User::factory()->create()->id);

    $send('jpeg', 'foto.jpg', 5 * 1024 * 1024);
    expect(fn () => $send('png', 'foto.png', 5 * 1024 * 1024 + 1))->toThrow(AttachmentRefused::class, 'La imagen pesa más de 5 MB, el máximo de WhatsApp para imágenes.');

    $send('pdf', 'grande.pdf', 16 * 1024 * 1024);
    expect(fn () => $send('mp4', 'video.mp4', 16 * 1024 * 1024 + 1))->toThrow(AttachmentRefused::class, 'El archivo pesa más de 16 MB, el máximo que se envía desde la consola.');

    expect($chat->sent())->toHaveCount(2)
        ->and(Storage::disk(config()->string('filesystems.conversation_files'))->allFiles())->toHaveCount(2);
});

it('refuses a file once the window closed, and keeps nothing of it', function (): void {
    $chat = replyChat();
    $conversation = answerable(['last_inbound_at' => now()->subHours(24)]);

    expect(fn () => app(SendAttachment::class)->handle($conversation, chatUpload(fileHeader('pdf'), 'cotizacion.pdf'), null, User::factory()->create()->id))
        ->toThrow(CannotSend::class, SendRefusal::WindowClosed->label());

    expect(ConversationMessage::query()->count())->toBe(0)
        ->and(Storage::disk(config()->string('filesystems.conversation_files'))->allFiles())->toBe([])
        ->and($chat->sent())->toBe([]);
});

it('keeps an audio without a caption: WhatsApp would not show it', function (): void {
    $chat = replyChat();

    $message = app(SendAttachment::class)->handle(answerable(), chatUpload(fileHeader('ogg'), 'nota.ogg'), 'Escucha esto', User::factory()->create()->id);

    expect($message->body)->toBeNull()
        ->and($chat->sent()[0])->toHaveKey('caption', null);
});

it('keeps why a file failed, with the file, to retry it', function (): void {
    $chat = replyChat();
    $chat->script(SendOutcome::failed(FailureCause::NoWhatsappAccount));

    $message = app(SendAttachment::class)->handle(answerable(), chatUpload(fileHeader('pdf'), 'cotizacion.pdf'), null, User::factory()->create()->id);

    expect($message->only(['status', 'failure_cause']))->toBe(['status' => MessageStatus::Failed, 'failure_cause' => FailureCause::NoWhatsappAccount])
        ->and(Storage::disk(config()->string('filesystems.conversation_files'))->exists($message->file_path ?? ''))->toBeTrue();
});

it('keeps the file pending in the database before asking Meta, and asks outside any transaction', function (): void {
    $seen = [];
    $level = DB::transactionLevel();
    replyProbe(new FakeWhatsAppChat, function (string $callbackId) use (&$seen): void {
        $seen = [DB::transactionLevel(), ConversationMessage::query()->find($callbackId)?->status];
    });

    app(SendAttachment::class)->handle(answerable(), chatUpload(fileHeader('pdf'), 'cotizacion.pdf'), null, User::factory()->create()->id);

    expect($seen)->toBe([$level, MessageStatus::Pending]);
});

it('cuts a name too long for its column', function (): void {
    replyChat();

    $message = app(SendAttachment::class)->handle(answerable(), chatUpload(fileHeader('pdf'), str_repeat('ñ', 300).'.pdf'), null, User::factory()->create()->id);

    expect(mb_strlen($message->file_name ?? ''))->toBe(255);
});

/**
 * A message of the staff that did not go out.
 *
 * @param  array<model-property<ConversationMessage>, mixed>  $attributes
 */
function failedMessage(Conversation $conversation, FailureCause $cause, array $attributes = []): ConversationMessage
{
    $message = ConversationMessage::factory()->for($conversation)->create([
        'direction' => MessageDirection::Outbound, 'type' => MessageType::Text, 'body' => 'Hola', 'status' => MessageStatus::Failed,
        'sent_by_user_id' => User::factory()->create()->id, 'provider_message_id' => null, 'occurred_at' => now()->subMinutes(5), ...$attributes,
    ]);
    $message->failure_cause = $cause;
    $message->save();

    return $message;
}

it('retries a failed reply as the same message: no second bubble, its cause gone, sent by whoever retried it', function (): void {
    $chat = replyChat();
    $chat->script(SendOutcome::accepted('wamid.RETRY'));
    $conversation = answerable();
    $failed = failedMessage($conversation, FailureCause::RateLimited);
    $user = User::factory()->create();

    $message = app(RetryMessage::class)->handle($failed, $user->id);

    expect($message->id)->toBe($failed->id)
        ->and($message->only(['status', 'failure_cause', 'provider_message_id', 'sent_by_user_id']))->toBe([
            'status' => MessageStatus::Sent, 'failure_cause' => null, 'provider_message_id' => 'wamid.RETRY', 'sent_by_user_id' => $user->id,
        ])
        ->and(ConversationMessage::query()->count())->toBe(1)
        ->and($chat->sent())->toBe([['kind' => 'text', 'to' => '+528186875767', 'content' => 'Hola', 'callbackId' => $failed->id.':2']])
        ->and($conversation->refresh()->awaiting_reply)->toBeFalse();
});

it('retries by hand a send whose outcome is uncertain, but never one that timed out', function (FailureCause $cause, bool $retried): void {
    $chat = replyChat();
    $failed = failedMessage(answerable(), $cause);

    $message = app(RetryMessage::class)->handle($failed, User::factory()->create()->id);

    expect($chat->sent())->toHaveCount($retried ? 1 : 0)
        ->and($message->status)->toBe($retried ? MessageStatus::Sent : MessageStatus::Failed)
        ->and($message->failure_cause)->toBe($retried ? null : $cause)
        ->and($failed->retryable())->toBe($retried);
})->with([
    'server error' => [FailureCause::ServerError, true],
    'unknown error' => [FailureCause::UnknownError, true],
    'no WhatsApp' => [FailureCause::NoWhatsappAccount, true],
    'timed out' => [FailureCause::TimedOut, false],
]);

it('retries nothing that did not fail, nor a message of the person', function (MessageStatus $status, MessageDirection $direction): void {
    $chat = replyChat();
    $message = ConversationMessage::factory()->for(answerable())->create(['direction' => $direction, 'type' => MessageType::Text, 'status' => $status]);

    expect(app(RetryMessage::class)->handle($message, User::factory()->create()->id)->status)->toBe($status)
        ->and($message->retryable())->toBeFalse()
        ->and($chat->sent())->toBe([]);
})->with([
    'pending' => [MessageStatus::Pending, MessageDirection::Outbound],
    'sent' => [MessageStatus::Sent, MessageDirection::Outbound],
    'read' => [MessageStatus::Read, MessageDirection::Outbound],
    'inbound' => [MessageStatus::Failed, MessageDirection::Inbound],
]);

it('retries a failed text only inside the window, and keeps its cause when refused', function (): void {
    $chat = replyChat();
    $failed = failedMessage(answerable(['last_inbound_at' => now()->subHours(24)]), FailureCause::RateLimited);

    expect(fn () => app(RetryMessage::class)->handle($failed, User::factory()->create()->id))->toThrow(CannotSend::class, SendRefusal::WindowClosed->label());
    expect($failed->refresh()->only(['status', 'failure_cause']))->toBe(['status' => MessageStatus::Failed, 'failure_cause' => FailureCause::RateLimited])
        ->and($chat->sent())->toBe([]);
});

it('retries nothing to a closed conversation, to a phone that opted out or while WhatsApp is paused', function (Closure $refuse, SendRefusal $refusal): void {
    $chat = replyChat();
    $conversation = answerable();
    $failed = failedMessage($conversation, FailureCause::RateLimited);
    $refuse($chat, $conversation);

    expect(fn () => app(RetryMessage::class)->handle($failed, User::factory()->create()->id))->toThrow(CannotSend::class, $refusal->label());
    expect($chat->sent())->toBe([]);
})->with([
    'closed' => [fn (FakeWhatsAppChat $chat, Conversation $conversation) => $conversation->forceFill(['closed_at' => now()])->save(), SendRefusal::Closed],
    'opted out' => [fn (FakeWhatsAppChat $chat) => $chat->optedOut = ['+528186875767'], SendRefusal::OptedOut],
    'paused' => [fn (FakeWhatsAppChat $chat) => $chat->available = false, SendRefusal::Unavailable],
]);

it('retries a failed resume minutes later: the same send, not another resume, so it neither counts nor restarts the 72 hours', function (): void {
    $this->freezeSecond();
    $chat = replyChat();
    $lastTemplate = now()->subMinutes(5);
    $conversation = Conversation::factory()->create([
        'phone' => '+528186875767', 'contact_name' => 'Laura Pérez', 'company' => 'Acme', 'last_inbound_at' => now()->subDays(5),
        'last_template_at' => $lastTemplate, 'unanswered_templates' => 2, 'last_message_at' => $lastTemplate,
    ]);
    $failed = failedMessage($conversation, FailureCause::RateLimited, ['type' => MessageType::Template, 'template' => 'demo_resume_v1', 'body' => null]);

    expect(app(RetryMessage::class)->handle($failed, User::factory()->create()->id)->status)->toBe(MessageStatus::Sent)
        ->and($chat->sent())->toBe([['kind' => 'template', 'to' => '+528186875767', 'content' => 'demo_resume_v1', 'callbackId' => $failed->id.':2', 'parameters' => ['Laura Pérez', 'Acme']]])
        ->and($conversation->refresh()->unanswered_templates)->toBe(2)
        ->and($conversation->last_template_at?->equalTo($lastTemplate))->toBeTrue();
});

it('retries a template only while Meta keeps it approved', function (): void {
    $chat = replyChat();
    $chat->disabledTemplates = ['demo_followup_v1'];
    $failed = failedMessage(answerable(), FailureCause::RateLimited, ['type' => MessageType::Template, 'template' => 'demo_followup_v1', 'body' => null]);

    expect(fn () => app(RetryMessage::class)->handle($failed, User::factory()->create()->id))->toThrow(CannotSend::class, SendRefusal::TemplatePending->label());
    expect($chat->sent())->toBe([]);
});

it('sends once when two people retry the same message at once', function (): void {
    $inner = new FakeWhatsAppChat;
    $failed = failedMessage(answerable(), FailureCause::RateLimited);
    $second = null;
    replyProbe($inner, function () use (&$second, $failed): void {
        $second ??= app(RetryMessage::class)->handle($failed, User::factory()->create()->id);
    });

    app(RetryMessage::class)->handle($failed, User::factory()->create()->id);

    expect($inner->sent())->toHaveCount(1)
        ->and($second?->status)->toBe(MessageStatus::Pending)
        ->and(ConversationMessage::query()->count())->toBe(1);
});

it('forgets the id Meta gave a send that failed afterwards, and keeps the new one', function (): void {
    $chat = replyChat();
    $chat->script(SendOutcome::accepted('wamid.NEW'));
    $failed = failedMessage(answerable(), FailureCause::RateLimited, ['provider_message_id' => 'wamid.OLD']);

    expect(app(RetryMessage::class)->handle($failed, User::factory()->create()->id)->provider_message_id)->toBe('wamid.NEW');
});

it('retries a failed file from the disk, the same file', function (): void {
    $chat = replyChat();
    $chat->script(SendOutcome::failed(FailureCause::RateLimited));
    $conversation = answerable();
    $failed = app(SendAttachment::class)->handle($conversation, chatUpload(fileHeader('pdf'), 'cotizacion.pdf'), 'La cotización', User::factory()->create()->id);

    $message = app(RetryMessage::class)->handle($failed, User::factory()->create()->id);

    expect($message->status)->toBe(MessageStatus::Sent)
        ->and($chat->sent()[1])->toBe(['kind' => 'media', 'to' => '+528186875767', 'content' => 'cotizacion.pdf', 'callbackId' => $failed->id.':2', 'caption' => 'La cotización']);
});

it('leaves a file whose copy is gone from the disk failed, never pending', function (): void {
    $chat = replyChat();
    $failed = failedMessage(answerable(), FailureCause::RateLimited, [
        'type' => MessageType::Document, 'body' => null, 'file_disk' => config()->string('filesystems.conversation_files'), 'file_path' => 'gone/file',
        'file_name' => 'cotizacion.pdf', 'file_mime' => 'application/pdf', 'file_size' => 10,
    ]);

    expect(fn () => app(RetryMessage::class)->handle($failed, User::factory()->create()->id))->toThrow(RuntimeException::class);
    expect($failed->refresh()->only(['status', 'failure_cause']))->toBe(['status' => MessageStatus::Failed, 'failure_cause' => FailureCause::UnknownError])
        ->and($chat->sent())->toBe([]);
});

it('retries an automatic answer that failed without leaving the conversation answered: it is still the automatic one', function (): void {
    replyChat();
    $conversation = answerable();
    $failed = failedMessage($conversation, FailureCause::UnknownError, ['automatic' => true, 'sent_by_user_id' => null]);

    $message = app(RetryMessage::class)->handle($failed, User::factory()->create()->id);

    expect($message->status)->toBe(MessageStatus::Sent)
        ->and($message->automatic)->toBeTrue()
        ->and($conversation->refresh()->awaiting_reply)->toBeTrue();
});

/** A conversation with three messages of the person nobody read, the newest last, and the team already told. */
function unreadConversation(): Conversation
{
    $conversation = answerable(['unread_count' => 3, 'team_notified_at' => now()->subMinutes(10)]);

    foreach (['wamid.IN1' => 30, 'wamid.IN3' => 10, 'wamid.IN2' => 20] as $id => $minutes) {
        ConversationMessage::factory()->for($conversation)->create([
            'direction' => MessageDirection::Inbound, 'type' => MessageType::Text, 'status' => MessageStatus::Delivered,
            'provider_message_id' => $id, 'occurred_at' => now()->subMinutes($minutes),
        ]);
    }

    ConversationMessage::factory()->for($conversation)->create([
        'direction' => MessageDirection::Outbound, 'type' => MessageType::Text, 'status' => MessageStatus::Sent, 'provider_message_id' => 'wamid.OUT', 'occurred_at' => now()->subMinutes(5),
    ]);

    return $conversation;
}

it('reads a conversation: nothing unread, and the person sees the blue checks on the newest message', function (): void {
    $chat = replyChat();
    $conversation = unreadConversation();

    app(ReadConversation::class)->handle($conversation);
    $conversation->refresh();

    expect($conversation->unread_count)->toBe(0)
        ->and($conversation->team_notified_at)->not->toBeNull()
        ->and($chat->read())->toBe(['wamid.IN3'])
        ->and(AuditEntry::query()->count())->toBe(0);
});

it('asks Meta for nothing when there was nothing unread', function (): void {
    $chat = replyChat();
    $conversation = unreadConversation();
    $conversation->forceFill(['unread_count' => 0])->save();

    app(ReadConversation::class)->handle($conversation);

    expect($chat->read())->toBe([]);
});

it('opens a conversation: read, the team may be told again of the next message, and the audit keeps every opening', function (): void {
    $chat = replyChat();
    $conversation = unreadConversation();
    $user = User::factory()->create();

    app(OpenConversation::class)->handle($conversation, $user->id);
    app(OpenConversation::class)->handle($conversation, $user->id);
    $conversation->refresh();

    expect($conversation->unread_count)->toBe(0)
        ->and($conversation->team_notified_at)->toBeNull()
        ->and($chat->read())->toBe(['wamid.IN3'])
        ->and(AuditEntry::query()->where('event', 'conversation.opened')->where('subject_id', $conversation->id)->count())->toBe(2);
});

it('logs replies, files, retries and openings by their ids, never the phone, the text, the file name nor the ids of Meta', function (): void {
    $lines = [];
    Log::listen(function (MessageLogged $entry) use (&$lines): void {
        $lines[] = $entry->message.' '.json_encode($entry->context, JSON_UNESCAPED_UNICODE);
    });
    $chat = replyChat();
    $chat->script(SendOutcome::accepted('wamid.REPLY', '528186875767'), SendOutcome::failed(FailureCause::RateLimited), SendOutcome::accepted('wamid.RETRY'));
    $conversation = unreadConversation();
    $user = User::factory()->create()->id;

    app(SendReply::class)->handle($conversation, 'Mi texto secreto', $user);
    $file = app(SendAttachment::class)->handle($conversation, chatUpload(fileHeader('pdf'), 'cotizacion-secreta.pdf'), 'Pie secreto', $user);
    app(RetryMessage::class)->handle($file, $user);
    app(OpenConversation::class)->handle($conversation, $user);
    $logged = implode("\n", $lines);

    expect($logged)->toContain('conversation.replied', 'conversation.file_attached', 'conversation.message_sent', 'conversation.message_failed', 'conversation.message_retried', 'conversation.read', 'conversation.opened')
        ->and($logged)->not->toContain('8186875767')
        ->and($logged)->not->toContain('secret')
        ->and($logged)->not->toContain('wamid');
});

it('retries no template once a newer one went out: that would be another resume, without its wait nor its count', function (): void {
    $chat = replyChat();
    $conversation = Conversation::factory()->create(['phone' => '+528186875767', 'last_inbound_at' => now()->subDays(9), 'last_template_at' => now()->subHour()]);
    $old = failedMessage($conversation, FailureCause::RateLimited, ['type' => MessageType::Template, 'template' => 'demo_resume_v1', 'body' => null, 'occurred_at' => now()->subDays(4)]);
    ConversationMessage::factory()->for($conversation)->create([
        'direction' => MessageDirection::Outbound, 'type' => MessageType::Template, 'template' => 'demo_resume_v1', 'status' => MessageStatus::Sent, 'occurred_at' => now()->subHour(),
    ]);

    expect(app(RetryMessage::class)->handle($old, User::factory()->create()->id)->status)->toBe(MessageStatus::Failed)
        ->and($chat->sent())->toBe([]);
});

it('moves a retried message to when it went out, so it answers whatever the person wrote before it', function (): void {
    $this->freezeSecond();
    replyChat();
    $conversation = answerable(['last_inbound_at' => now()->subMinute()]);
    $failed = failedMessage($conversation, FailureCause::RateLimited, ['occurred_at' => now()->subMinutes(5)]);

    $message = app(RetryMessage::class)->handle($failed, User::factory()->create()->id);
    $conversation->refresh();

    expect($message->occurred_at->equalTo(now()))->toBeTrue()
        ->and($conversation->last_message_at->equalTo(now()))->toBeTrue()
        ->and($conversation->awaiting_reply)->toBeFalse();
});

/** A status of Meta for a message of a conversation, as Messaging offers it. */
function metaStatus(string $status, string $wamid, ?string $callback, ?FailureCause $cause = null): bool
{
    return app(ApplyMessageStatus::class)->handle(new ChatStatus($wamid, $callback, $status, 1_795_000_100, $cause?->value));
}

it('ignores a late status of the attempt before a retry: the retried message stays sent with its new id', function (): void {
    $chat = replyChat();
    $chat->script(SendOutcome::accepted('wamid.ONE'), SendOutcome::accepted('wamid.TWO'));
    $message = app(SendReply::class)->handle(answerable(), 'Hola', User::factory()->create()->id);
    $firstCallback = $message->callbackId();

    metaStatus('failed', 'wamid.ONE', $firstCallback, FailureCause::RateLimited);
    $retried = app(RetryMessage::class)->handle($message, User::factory()->create()->id);

    expect(metaStatus('failed', 'wamid.ONE', $firstCallback, FailureCause::RateLimited))->toBeTrue()
        ->and(metaStatus('delivered', 'wamid.ONE', $firstCallback))->toBeTrue()
        ->and($retried->refresh()->only(['status', 'provider_message_id', 'failure_cause', 'attempt']))->toBe(['status' => MessageStatus::Sent, 'provider_message_id' => 'wamid.TWO', 'failure_cause' => null, 'attempt' => 2])
        ->and(array_column($chat->sent(), 'callbackId'))->toBe([$message->id, $message->id.':2'])
        ->and($retried->callbackId())->toBe($message->id.':2');
});

it('never takes the id of an earlier attempt that arrives while the retry is on its way, even one that never had an id', function (): void {
    $inner = new FakeWhatsAppChat;
    $inner->script(SendOutcome::accepted('wamid.NEW'));
    $failed = failedMessage(answerable(), FailureCause::RateLimited);
    $answered = null;
    replyProbe($inner, function () use (&$answered, $failed): void {
        $answered = metaStatus('delivered', 'wamid.OLD', $failed->id);
    });

    $message = app(RetryMessage::class)->handle($failed, User::factory()->create()->id);

    expect($answered)->toBeTrue()
        ->and($message->only(['status', 'provider_message_id']))->toBe(['status' => MessageStatus::Sent, 'provider_message_id' => 'wamid.NEW']);
});

it('keeps no answer of Meta to an attempt that a retry already replaced', function (): void {
    replyChat();
    $failed = failedMessage(answerable(), FailureCause::RateLimited);
    $first = $failed->replicate();
    $first->id = $failed->id;
    $failed->forceFill(['status' => MessageStatus::Pending, 'attempt' => 2])->save();
    $failed->failure_cause = null;
    $failed->save();

    app(Outbox::class)->keep($first, SendOutcome::accepted('wamid.LATE'));

    expect($failed->refresh()->only(['status', 'provider_message_id']))->toBe(['status' => MessageStatus::Pending, 'provider_message_id' => null]);
});

it('does not leave the conversation answered by a send Meta failed before it answered the request', function (): void {
    $inner = new FakeWhatsAppChat;
    $inner->script(SendOutcome::accepted('wamid.X'));
    replyProbe($inner, function (string $callbackId): void {
        metaStatus('failed', 'wamid.X', $callbackId, FailureCause::RateLimited);
    });
    $conversation = answerable();

    $message = app(SendReply::class)->handle($conversation, 'Hola', User::factory()->create()->id);

    expect($message->status)->toBe(MessageStatus::Failed)
        ->and($conversation->refresh()->awaiting_reply)->toBeTrue();
});

it('measures a file itself, never trusting the size it was handed', function (): void {
    replyChat();
    $big = chatUpload(fileHeader('jpeg'), 'foto.jpg', 5 * 1024 * 1024 + 1);
    $small = chatUpload(fileHeader('pdf'), 'cotizacion.pdf');

    expect(fn () => app(SendAttachment::class)->handle(answerable(), new ChatMediaFile($big->path, 'image/jpeg', 'foto.jpg', 10), null, User::factory()->create()->id))
        ->toThrow(AttachmentRefused::class, 'La imagen pesa más de 5 MB, el máximo de WhatsApp para imágenes.');

    $message = app(SendAttachment::class)->handle(Conversation::query()->sole(), new ChatMediaFile($small->path, 'application/pdf', 'cotizacion.pdf', 999_999_999), null, User::factory()->create()->id);

    expect($message->file_size)->toBe($small->size);
});

it('leaves no message and no piece of the file when the disk fails to keep it', function (Closure $write): void {
    $chat = replyChat();
    $conversation = answerable();
    $deleted = [];
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('writeStream')->andReturnUsing($write);
    $disk->shouldReceive('delete')->andReturnUsing(function (string $path) use (&$deleted): bool {
        $deleted[] = $path;

        return true;
    });
    Storage::shouldReceive('disk')->andReturn($disk);

    expect(fn () => app(SendAttachment::class)->handle($conversation, chatUpload(fileHeader('pdf'), 'cotizacion.pdf'), null, User::factory()->create()->id))
        ->toThrow(RuntimeException::class);

    expect($deleted)->toHaveCount(1)
        ->and($deleted[0])->toStartWith($conversation->id.'/')
        ->and(ConversationMessage::query()->count())->toBe(0)
        ->and($chat->sent())->toBe([]);
})->with([
    'refused' => [fn (): bool => false],
    'broken mid-write' => [fn () => throw new RuntimeException('R2 down.')],
]);

it('gives the conversation back its wait when Meta fails, after taking it, the only reply to the person', function (): void {
    $chat = replyChat();
    $chat->script(SendOutcome::accepted('wamid.LATE_FAIL'));
    $conversation = answerable();
    $message = app(SendReply::class)->handle($conversation, 'Hola', User::factory()->create()->id);
    expect($conversation->refresh()->awaiting_reply)->toBeFalse();

    metaStatus('failed', 'wamid.LATE_FAIL', $message->callbackId(), FailureCause::RateLimited);

    expect($conversation->refresh()->awaiting_reply)->toBeTrue();
});

it('keeps the conversation answered when another reply since the person wrote still stands', function (): void {
    $chat = replyChat();
    $chat->script(SendOutcome::accepted('wamid.FIRST'), SendOutcome::accepted('wamid.SECOND'));
    $conversation = answerable();
    $user = User::factory()->create();
    app(SendReply::class)->handle($conversation, 'Hola', $user->id);
    $second = app(SendReply::class)->handle($conversation, '¿Te queda el martes?', $user->id);

    metaStatus('failed', 'wamid.SECOND', $second->callbackId(), FailureCause::RateLimited);

    expect($conversation->refresh()->awaiting_reply)->toBeFalse();
});

it('awaits nothing after a failed send to a person who never wrote, to a closed conversation, or of an automatic answer', function (Closure $setUp): void {
    $chat = replyChat();
    $chat->script(SendOutcome::accepted('wamid.ANY'));
    [$conversation, $message] = $setUp();

    metaStatus('failed', 'wamid.ANY', $message->callbackId(), FailureCause::RateLimited);

    expect($conversation->refresh()->awaiting_reply)->toBeFalse();
})->with([
    'never wrote' => [function (): array {
        $conversation = Conversation::factory()->create(['last_inbound_at' => null, 'awaiting_reply' => false]);

        return [$conversation, ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Outbound, 'type' => MessageType::Template, 'status' => MessageStatus::Sent, 'provider_message_id' => 'wamid.ANY'])];
    }],
    'closed' => [function (): array {
        $conversation = answerable(['closed_at' => now(), 'awaiting_reply' => false]);

        return [$conversation, ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Outbound, 'status' => MessageStatus::Sent, 'provider_message_id' => 'wamid.ANY', 'sent_by_user_id' => User::factory()->create()->id])];
    }],
    'automatic' => [function (): array {
        $conversation = answerable(['awaiting_reply' => true]);
        $conversation->forceFill(['awaiting_reply' => false])->save();

        return [$conversation, ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Outbound, 'status' => MessageStatus::Sent, 'provider_message_id' => 'wamid.ANY', 'automatic' => true])];
    }],
]);
