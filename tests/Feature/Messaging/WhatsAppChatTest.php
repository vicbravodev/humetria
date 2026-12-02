<?php

declare(strict_types=1);

use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\ChatMediaFile;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\OutboundMessage;
use App\Modules\Messaging\Data\SendOutcome;
use App\Modules\Messaging\Models\OptOut;
use App\Modules\Messaging\Models\Pause;
use App\Modules\Messaging\Providers\MessagingServiceProvider;
use App\Modules\Messaging\Support\CloudApiWhatsAppChat;
use App\Modules\Messaging\Support\FakeWhatsAppChat;
use App\Modules\Messaging\Support\MetaCloudApi;
use App\Modules\Messaging\Support\NullWhatsAppChat;
use App\Modules\Messaging\Support\PhoneForMeta;
use App\Modules\Messaging\Support\RecipientHash;
use App\Modules\Messaging\Support\TemplateDefinition;
use App\Modules\Messaging\Support\TemplateRegistry;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

mutates(CloudApiWhatsAppChat::class, MetaCloudApi::class, NullWhatsAppChat::class, FakeWhatsAppChat::class, PhoneForMeta::class, MessagingServiceProvider::class);

function cloudChat(): CloudApiWhatsAppChat
{
    config([
        'whatsapp.enabled' => true,
        'whatsapp.paused' => false,
        'whatsapp.base_url' => 'https://graph.example.test',
        'whatsapp.api_version' => 'v99.0',
        'whatsapp.phone_number_id' => '1234567890',
        'whatsapp.access_token' => 'the-access-token',
        'whatsapp.timeout_seconds' => 3,
        'messaging.recipient_keys' => [1 => base64_encode('a-key')],
    ]);

    return app(CloudApiWhatsAppChat::class);
}

function acceptedByMeta(string $id = 'wamid.ABC', string $waId = '5218112345678'): void
{
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response(['contacts' => [['input' => '528112345678', 'wa_id' => $waId]], 'messages' => [['id' => $id]]], 200)]);
}

it('writes any valid number as Meta takes it: a Mexican one as 52 and ten digits, another one with its country', function (?string $stored, ?string $expected): void {
    expect((new PhoneForMeta)->toMetaInternational($stored))->toBe($expected);
})->with([
    'null' => [null, null],
    'not a number' => ['abc', null],
    'Mexico' => ['+528186875767', '528186875767'],
    'the old 521 form' => ['+5218186875767', '528186875767'],
    'the United States' => ['+14155552671', '14155552671'],
    'Spain' => ['+34612345678', '34612345678'],
    'too short' => ['+52818687', null],
]);

it('sends a demo template with its named parameters and our message id as callback data', function (): void {
    acceptedByMeta();

    $outcome = cloudChat()->template('+528112345678', 'demo_followup_v1', ['Ana', 'Acme'], 'message-uuid');

    expect($outcome->isAccepted())->toBeTrue()
        ->and($outcome->providerMessageId)->toBe('wamid.ABC')
        ->and($outcome->recipientWaId)->toBe('5218112345678');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.example.test/v99.0/1234567890/messages'
        && $request->hasHeader('Authorization', 'Bearer the-access-token')
        && $request->data() === [
            'messaging_product' => 'whatsapp',
            'to' => '528112345678',
            'type' => 'template',
            'biz_opaque_callback_data' => 'message-uuid',
            'template' => [
                'name' => 'demo_followup_v1',
                'language' => ['code' => 'es_MX'],
                'components' => [['type' => 'body', 'parameters' => [
                    ['type' => 'text', 'parameter_name' => 'nombre', 'text' => 'Ana'],
                    ['type' => 'text', 'parameter_name' => 'empresa', 'text' => 'Acme'],
                ]]],
            ],
        ]);
});

/** @param list<string> $parameters */
function templateComponents(string $key, array $parameters, string $suffix = ''): mixed
{
    return data_get(app(MetaCloudApi::class)->templatePayload(new OutboundMessage('+528112345678', $key, 'es_MX', $parameters, $suffix, 'id'), '528112345678'), 'template.components');
}

it('builds every template body the way both senders share it: header, body, link button and verification code', function (): void {
    $registry = new TemplateRegistry;
    $withHeader = new TemplateDefinition(
        key: 'headed_v1',
        language: 'es_MX',
        body: 'Le escribimos de parte de {{empresa}}.',
        examples: ['empresa' => 'Industrias Ejemplo'],
        header: 'Encuesta de {{empresa}}',
        footer: null,
        buttons: [],
    );
    (new ReflectionProperty($registry, 'templates'))->setValue($registry, [...$registry->all(), 'headed_v1' => $withHeader]);
    app()->instance(TemplateRegistry::class, $registry);

    expect(templateComponents('headed_v1', ['Acme']))->toBe([
        ['type' => 'header', 'parameters' => [['type' => 'text', 'parameter_name' => 'empresa', 'text' => 'Acme']]],
        ['type' => 'body', 'parameters' => [['type' => 'text', 'parameter_name' => 'empresa', 'text' => 'Acme']]],
    ])
        ->and(templateComponents('survey_invite_v1', ['Acme', '12 de mayo'], 'the-token'))->toBe([
            ['type' => 'body', 'parameters' => [
                ['type' => 'text', 'parameter_name' => 'empresa', 'text' => 'Acme'],
                ['type' => 'text', 'parameter_name' => 'fecha_limite', 'text' => '12 de mayo'],
            ]],
            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => 'the-token']]],
        ])
        ->and(templateComponents('proof_code_v1', ['123456']))->toBe([
            ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => '123456']]],
            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => '123456']]],
        ])
        ->and(fn () => templateComponents('proof_code_v1', []))->toThrow(InvalidArgumentException::class)
        ->and(fn () => templateComponents('demo_followup_v1', ['Ana']))->toThrow(InvalidArgumentException::class);
});

it('sends a free text with our message id as callback data', function (): void {
    acceptedByMeta('wamid.TXT');

    $outcome = cloudChat()->text('+528112345678', 'Hola, ¿te acomoda el jueves?', 'message-uuid');

    expect($outcome->providerMessageId)->toBe('wamid.TXT');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.example.test/v99.0/1234567890/messages'
        && $request->data() === [
            'messaging_product' => 'whatsapp',
            'to' => '528112345678',
            'type' => 'text',
            'biz_opaque_callback_data' => 'message-uuid',
            'text' => ['body' => 'Hola, ¿te acomoda el jueves?'],
        ]);
});

it('writes to a phone outside Mexico', function (): void {
    acceptedByMeta(waId: '14155552671');

    $outcome = cloudChat()->text('+14155552671', 'Hello', 'message-uuid');

    expect($outcome->isAccepted())->toBeTrue()->and($outcome->recipientWaId)->toBe('14155552671');
    Http::assertSent(fn (Request $request): bool => $request->data()['to'] === '14155552671');
});

it('sends nothing to a phone that is not a number', function (): void {
    Http::preventStrayRequests();
    Http::fake();

    expect(cloudChat()->text('not a phone', 'Hola', 'message-uuid')->cause)->toBe(FailureCause::NoWhatsappAccount);
    Http::assertNothingSent();
});

it('answers each Meta error with its cause', function (int $status, array|string $body, FailureCause $cause): void {
    Http::fake(['*' => Http::response($body, $status)]);

    expect(cloudChat()->text('+528112345678', 'Hola', 'message-uuid')->cause)->toBe($cause);
})->with([
    'outside the window' => [400, ['error' => ['code' => 131047]], FailureCause::OutsideWindow],
    'rate limit by status' => [429, ['error' => ['code' => 4242]], FailureCause::RateLimited],
    'no code, server status' => [502, 'bad gateway', FailureCause::ServerError],
    'accepted without an id' => [200, ['messages' => []], FailureCause::ServerError],
    'accepted with an empty id' => [200, ['messages' => [['id' => '']]], FailureCause::ServerError],
]);

it('answers timed_out when the connection fails, since it cannot know whether the message left', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('timeout'));

    expect(cloudChat()->template('+528112345678', 'demo_resume_v1', ['Ana', 'Acme'], 'message-uuid')->cause)->toBe(FailureCause::TimedOut);
});

it('accepts without a wa_id when Meta does not give one', function (): void {
    Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.ABC']]], 200)]);

    $outcome = cloudChat()->text('+528112345678', 'Hola', 'message-uuid');

    expect($outcome->providerMessageId)->toBe('wamid.ABC')->and($outcome->recipientWaId)->toBeNull();
});

function chatFile(string $mime, string $name): ChatMediaFile
{
    $path = (string) tempnam(sys_get_temp_dir(), 'chat');
    file_put_contents($path, 'the-bytes');
    register_shutdown_function(static fn (): bool => is_file($path) && unlink($path));

    return new ChatMediaFile($path, $mime, $name, 9);
}

function mediaAcceptedByMeta(): void
{
    Http::preventStrayRequests();
    Http::fake([
        'graph.example.test/v99.0/1234567890/media' => Http::response(['id' => 'media-123'], 200),
        'graph.example.test/v99.0/1234567890/messages' => Http::response(['contacts' => [['wa_id' => '5218112345678']], 'messages' => [['id' => 'wamid.FILE']]], 200),
    ]);
}

it('uploads a file to the number and sends it by its id, with our message id as callback data', function (): void {
    mediaAcceptedByMeta();

    $outcome = cloudChat()->media('+528112345678', chatFile('application/pdf', 'Propuesta.pdf'), 'message-uuid', 'Te comparto la propuesta');

    expect($outcome->providerMessageId)->toBe('wamid.FILE')->and($outcome->recipientWaId)->toBe('5218112345678');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.example.test/v99.0/1234567890/media'
        && $request->hasHeader('Authorization', 'Bearer the-access-token')
        && $request->isMultipart()
        && $request->hasFile('file', 'the-bytes', 'Propuesta.pdf')
        && in_array(['name' => 'messaging_product', 'contents' => 'whatsapp'], $request->data(), true)
        && in_array(['name' => 'type', 'contents' => 'application/pdf'], $request->data(), true));
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.example.test/v99.0/1234567890/messages'
        && $request->data() === [
            'messaging_product' => 'whatsapp',
            'to' => '528112345678',
            'type' => 'document',
            'biz_opaque_callback_data' => 'message-uuid',
            'document' => ['id' => 'media-123', 'caption' => 'Te comparto la propuesta', 'filename' => 'Propuesta.pdf'],
        ]);
});

it('sends each kind of file as Meta names it: the caption where it fits, the name only on a document', function (string $mime, ?string $caption, string $type, array $object): void {
    mediaAcceptedByMeta();

    cloudChat()->media('+14155552671', chatFile($mime, 'archivo'), 'message-uuid', $caption);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.example.test/v99.0/1234567890/messages'
        && $request->data()['to'] === '14155552671'
        && $request->data()['type'] === $type
        && $request->data()[$type] === $object);
})->with([
    'image' => ['image/jpeg', 'Mira', 'image', ['id' => 'media-123', 'caption' => 'Mira']],
    'video' => ['video/mp4', 'Mira', 'video', ['id' => 'media-123', 'caption' => 'Mira']],
    'audio, which takes no caption' => ['audio/ogg', 'Escucha', 'audio', ['id' => 'media-123']],
    'document without caption' => ['text/plain', null, 'document', ['id' => 'media-123', 'filename' => 'archivo']],
]);

it('sends no file when its upload fails, and says why', function (mixed $upload, FailureCause $cause): void {
    Http::preventStrayRequests();
    Http::fake(['*/media' => $upload]);

    expect(cloudChat()->media('+528112345678', chatFile('image/png', 'foto.png'), 'message-uuid', null)->cause)->toBe($cause);
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/messages'));
})->with([
    'a Meta error' => [fn () => Http::response(['error' => ['code' => 190]], 401), FailureCause::InvalidToken],
    'no media id' => [fn () => Http::response([], 200), FailureCause::ServerError],
    'an empty media id' => [fn () => Http::response(['id' => ''], 200), FailureCause::ServerError],
    'the connection, which leaves nothing sent and may be retried' => [fn () => fn (): never => throw new ConnectionException('timeout'), FailureCause::ServerError],
]);

it('uploads nothing for a phone that is not a number', function (): void {
    Http::preventStrayRequests();
    Http::fake();

    expect(cloudChat()->media('not a phone', chatFile('image/png', 'foto.png'), 'message-uuid', null)->cause)->toBe(FailureCause::NoWhatsappAccount);
    Http::assertNothingSent();
});

function downloadTarget(): string
{
    $path = sys_get_temp_dir().'/chat-download-'.bin2hex(random_bytes(6));
    register_shutdown_function(static fn (): bool => is_file($path) && unlink($path));

    return $path;
}

/** @param array<mixed> $media the JSON body Meta answers for the media id */
function mediaOnMeta(array $media, mixed $file = null): void
{
    Http::preventStrayRequests();
    Http::fake([
        'graph.example.test/v99.0/media-9' => Http::response($media, 200),
        'lookaside.fbsbx.com/*' => $file ?? Http::response('the-bytes', 200),
    ]);
}

it('downloads a received file by its id: asks Meta for its address and streams it to disk with the token', function (): void {
    mediaOnMeta(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=9', 'mime_type' => 'image/jpeg', 'file_size' => 9, 'id' => 'media-9']);
    $path = downloadTarget();

    $file = cloudChat()->download('media-9', $path, 9);

    expect($file)->toEqual(new ChatMediaFile($path, 'image/jpeg', basename($path), 9))
        ->and(file_get_contents($path))->toBe('the-bytes');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->url() === 'https://graph.example.test/v99.0/media-9'
        && $request->hasHeader('Authorization', 'Bearer the-access-token'));
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=9'
        && $request->hasHeader('Authorization', 'Bearer the-access-token'));
});

it('does not download a file Meta says is over the limit', function (): void {
    mediaOnMeta(['url' => 'https://lookaside.fbsbx.com/f', 'mime_type' => 'video/mp4', 'file_size' => 10, 'id' => 'media-9']);
    $path = downloadTarget();

    expect(cloudChat()->download('media-9', $path, 9))->toBeNull()
        ->and(is_file($path))->toBeFalse();
    Http::assertSentCount(1);
});

it('throws away a download that turns out over the limit', function (): void {
    mediaOnMeta(['url' => 'https://lookaside.fbsbx.com/f', 'mime_type' => 'video/mp4', 'id' => 'media-9'], Http::response('ten bytes!', 200));
    $path = downloadTarget();

    expect(cloudChat()->download('media-9', $path, 9))->toBeNull()
        ->and(is_file($path))->toBeFalse();
});

it('answers null and leaves no file when the download fails', function (array $media, mixed $file): void {
    mediaOnMeta($media, $file);
    $path = downloadTarget();

    expect(cloudChat()->download('media-9', $path, 100))->toBeNull()
        ->and(is_file($path))->toBeFalse();
})->with([
    'the file answers an error' => [['url' => 'https://lookaside.fbsbx.com/f', 'mime_type' => 'image/png'], fn () => Http::response('gone', 404)],
    'the file connection fails' => [['url' => 'https://lookaside.fbsbx.com/f', 'mime_type' => 'image/png'], fn () => fn (): never => throw new ConnectionException('timeout')],
    'no address' => [['mime_type' => 'image/png'], null],
    'no mime type' => [['url' => 'https://lookaside.fbsbx.com/f'], null],
]);

it('sends the token only to a Meta host over https', function (string $url): void {
    mediaOnMeta(['url' => $url, 'mime_type' => 'image/png', 'file_size' => 9]);
    Http::fake(['*' => Http::response('the-bytes', 200)]);
    $path = downloadTarget();

    expect(cloudChat()->download('media-9', $path, 100))->toBeNull()
        ->and(is_file($path))->toBeFalse();
    Http::assertSentCount(1);
})->with([
    'a foreign host' => ['https://evil.example.test/f'],
    'a host that only ends like Meta' => ['https://evilfbsbx.com/f'],
    'plain http' => ['http://lookaside.fbsbx.com/f'],
    'no host' => ['https:///f'],
    'not a url' => ['lookaside.fbsbx.com/f'],
]);

it('accepts every Meta host of the list, and the list is config', function (string $url): void {
    mediaOnMeta(['url' => $url, 'mime_type' => 'image/png', 'file_size' => 9]);
    Http::fake(['*' => Http::response('the-bytes', 200)]);

    expect(cloudChat()->download('media-9', downloadTarget(), 100))->not->toBeNull();
})->with([
    'fbsbx' => ['https://lookaside.fbsbx.com/f'],
    'facebook' => ['https://lookaside.facebook.com/f'],
    'whatsapp' => ['https://mmg.whatsapp.net/f'],
]);

it('reads the allowed media hosts from config', function (): void {
    $chat = cloudChat();
    config(['whatsapp.media_hosts' => ['.example.test']]);
    mediaOnMeta(['url' => 'https://files.example.test/f', 'mime_type' => 'image/png', 'file_size' => 9]);
    Http::fake(['*' => Http::response('the-bytes', 200)]);

    expect($chat->download('media-9', downloadTarget(), 100))->not->toBeNull();
});

it('gives the file its own, longer timeout', function (): void {
    $chat = cloudChat();
    config(['whatsapp.download_timeout_seconds' => 77]);
    $options = [];
    Http::preventStrayRequests();
    Http::fake([
        'graph.example.test/*' => Http::response(['url' => 'https://lookaside.fbsbx.com/f', 'mime_type' => 'image/png'], 200),
        'lookaside.fbsbx.com/*' => function (Request $request, array $sent) use (&$options) {
            $options = $sent;

            return Http::response('the-bytes', 200);
        },
    ]);

    $chat->download('media-9', downloadTarget(), 100);

    expect($options['timeout'] ?? null)->toBe(77)
        ->and($options['connect_timeout'] ?? null)->toBe(3);
});

it('asks Meta for no media id outside its charset', function (string $id): void {
    Http::preventStrayRequests();
    Http::fake();

    expect(cloudChat()->download($id, downloadTarget(), 100))->toBeNull();
    Http::assertNothingSent();
})->with([
    'a path' => ['../1234567890/messages'],
    'a query' => ['123?fields=x'],
    'empty' => [''],
    'spaces' => ['12 34'],
]);

it('ships the media hosts and the download timeout', function (): void {
    expect(config('whatsapp.media_hosts'))->toBe(['.fbsbx.com', '.facebook.com', '.whatsapp.net'])
        ->and(config('whatsapp.download_timeout_seconds'))->toBe(120);
});

it('answers null when Meta does not know the id or cannot be reached', function (mixed $lookup): void {
    Http::preventStrayRequests();
    Http::fake(['graph.example.test/*' => $lookup]);

    expect(cloudChat()->download('media-9', downloadTarget(), 100))->toBeNull();
})->with([
    'unknown id' => [fn () => Http::response(['error' => ['code' => 100]], 404)],
    'connection' => [fn () => fn (): never => throw new ConnectionException('timeout')],
]);

it('marks a message as read in WhatsApp', function (): void {
    acceptedByMeta();

    cloudChat()->markRead('wamid.IN');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.example.test/v99.0/1234567890/messages'
        && $request->hasHeader('Authorization', 'Bearer the-access-token')
        && $request->data() === ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => 'wamid.IN']);
});

it('never throws nor logs when marking read fails', function (): void {
    $logged = [];
    Log::listen(function (MessageLogged $entry) use (&$logged): void {
        $logged[] = $entry->message;
    });
    Http::fake(['*' => Http::sequence()->push(['error' => ['code' => 100]], 400)->pushFailedConnection()]);
    $chat = cloudChat();

    $chat->markRead('wamid.IN');
    $chat->markRead('wamid.IN');

    Http::assertSentCount(2);
    expect($logged)->toBe([]);
});

it('is available only while the function is on and no pause is open', function (): void {
    $chat = cloudChat();

    expect($chat->available())->toBeTrue();

    config(['whatsapp.paused' => true]);
    expect($chat->available())->toBeFalse();

    config(['whatsapp.paused' => false]);
    Pause::query()->create(['reason' => 'failure_rate', 'started_at' => now()]);
    expect($chat->available())->toBeFalse();
});

it('tells the function off from a pause: the Cloud API chat is on even while paused, the null one never, the fake as the test turns it', function (): void {
    $cloud = cloudChat();
    config(['whatsapp.paused' => true]);
    $fake = new FakeWhatsAppChat;

    expect($cloud->enabled())->toBeTrue()
        ->and($cloud->available())->toBeFalse()
        ->and((new NullWhatsAppChat)->enabled())->toBeFalse()
        ->and($fake->enabled())->toBeTrue()
        ->and($fake->available())->toBeTrue();

    $fake->enabled = false;
    expect($fake->enabled())->toBeFalse()
        ->and($fake->available())->toBeFalse();
});

it('says a phone opted out when any opt-out of it stands, for every company or for one', function (): void {
    $chat = cloudChat();
    $hashes = app(RecipientHash::class);

    expect($chat->optedOut('+528112345678'))->toBeFalse();

    OptOut::factory()->global()->create(['recipient_hash' => $hashes->current('+528112345678')['hash']]);
    OptOut::factory()->create(['recipient_hash' => $hashes->current('+528187654321')['hash']]);

    expect($chat->optedOut('+528112345678'))->toBeTrue()
        ->and($chat->optedOut('+5218112345678'))->toBeTrue()
        ->and($chat->optedOut('+528187654321'))->toBeTrue()
        ->and($chat->optedOut('+528100000000'))->toBeFalse()
        ->and($chat->optedOut('not a phone'))->toBeFalse();
});

it('says whether a template may go out', function (): void {
    $chat = cloudChat();
    config(['whatsapp.templates.enabled' => ['demo_resume_v1']]);

    expect($chat->templateEnabled('demo_resume_v1'))->toBeTrue()
        ->and($chat->templateEnabled('demo_followup_v1'))->toBeFalse()
        ->and($chat->templateEnabled('not_a_template'))->toBeFalse();
});

it('binds the null chat while the function is off and the Cloud API one when on', function (): void {
    expect(app(WhatsAppChat::class))->toBeInstanceOf(NullWhatsAppChat::class);

    config(['whatsapp.enabled' => true, 'messaging.recipient_keys' => [1 => base64_encode('a-key')]]);
    app()->forgetInstance(WhatsAppChat::class);
    (new MessagingServiceProvider(app()))->register();

    expect(app(WhatsAppChat::class))->toBeInstanceOf(CloudApiWhatsAppChat::class);
});

it('offers nothing and sends nothing while the function is off', function (): void {
    Http::preventStrayRequests();
    Http::fake();
    $chat = new NullWhatsAppChat;

    $chat->markRead('wamid.IN');

    expect($chat->available())->toBeFalse()
        ->and($chat->optedOut('+528112345678'))->toBeFalse()
        ->and($chat->templateEnabled('demo_followup_v1'))->toBeFalse()
        ->and($chat->template('+528112345678', 'demo_followup_v1', ['Ana', 'Acme'], 'id')->cause)->toBe(FailureCause::Disabled)
        ->and($chat->text('+528112345678', 'Hola', 'id')->cause)->toBe(FailureCause::Disabled)
        ->and($chat->media('+528112345678', chatFile('image/png', 'foto.png'), 'id', null)->cause)->toBe(FailureCause::Disabled)
        ->and($chat->download('media-9', downloadTarget(), 100))->toBeNull();
    Http::assertNothingSent();
});

it('fakes the chat for the tests: scripted outcomes in order, then accepted, and what it was asked', function (): void {
    $chat = new FakeWhatsAppChat;
    $chat->script(SendOutcome::failed(FailureCause::OutsideWindow));

    $first = $chat->text('+528111111111', 'Hola', 'id-1');
    $second = $chat->template('+528122222222', 'demo_followup_v1', ['Ana', 'Acme'], 'id-2');
    $third = $chat->text('+528111111111', 'Otra', 'id-3');
    $chat->media('+528111111111', chatFile('image/png', 'foto.png'), 'id-4', 'Mira');
    $chat->markRead('wamid.IN');

    expect($first->cause)->toBe(FailureCause::OutsideWindow)
        ->and($second->isAccepted())->toBeTrue()
        ->and($third->providerMessageId)->not->toBe($second->providerMessageId)
        ->and($chat->sent())->toBe([
            ['kind' => 'text', 'to' => '+528111111111', 'content' => 'Hola', 'callbackId' => 'id-1'],
            ['kind' => 'template', 'to' => '+528122222222', 'content' => 'demo_followup_v1', 'callbackId' => 'id-2', 'parameters' => ['Ana', 'Acme']],
            ['kind' => 'text', 'to' => '+528111111111', 'content' => 'Otra', 'callbackId' => 'id-3'],
            ['kind' => 'media', 'to' => '+528111111111', 'content' => 'foto.png', 'callbackId' => 'id-4', 'caption' => 'Mira'],
        ])
        ->and($chat->read())->toBe(['wamid.IN']);
});

it('fakes downloads: the scripted file, or null', function (): void {
    $chat = new FakeWhatsAppChat;
    $file = new ChatMediaFile('/tmp/x', 'image/png', 'x', 3);

    expect($chat->download('media-1', '/tmp/x', 100))->toBeNull();

    $chat->downloads = ['media-1' => $file];

    expect($chat->download('media-1', '/tmp/x', 100))->toBe($file)
        ->and($chat->download('media-2', '/tmp/x', 100))->toBeNull();
});

it('fakes the switches the tests turn', function (): void {
    $chat = new FakeWhatsAppChat;

    expect($chat->available())->toBeTrue()
        ->and($chat->optedOut('+528111111111'))->toBeFalse()
        ->and($chat->templateEnabled('demo_followup_v1'))->toBeTrue();

    $chat->available = false;
    $chat->optedOut = ['+528111111111'];
    $chat->disabledTemplates = ['demo_followup_v1'];

    expect($chat->available())->toBeFalse()
        ->and($chat->optedOut('+528111111111'))->toBeTrue()
        ->and($chat->optedOut('+528122222222'))->toBeFalse()
        ->and($chat->templateEnabled('demo_followup_v1'))->toBeFalse()
        ->and($chat->templateEnabled('demo_resume_v1'))->toBeTrue();
});
