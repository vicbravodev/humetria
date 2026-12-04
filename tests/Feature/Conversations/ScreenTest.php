<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Conversations\Actions\ListConversations;
use App\Modules\Conversations\Enums\DownloadStatus;
use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Support\ConversationFiles;
use App\Modules\Conversations\Support\ConversationPages;
use App\Modules\Conversations\Support\SendRules;
use App\Modules\Conversations\Support\TemplateTexts;
use App\Modules\Demos\Models\DemoRequest;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\SendOutcome;
use App\Modules\Messaging\Support\FakeWhatsAppChat;
use App\Modules\Messaging\Support\TemplateRegistry;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Support\Header;
use Inertia\Testing\AssertableInertia as Assert;

mutates(ListConversations::class, ConversationPages::class, ConversationFiles::class, TemplateTexts::class, SendRules::class);

function screenChat(): FakeWhatsAppChat
{
    $chat = new FakeWhatsAppChat;
    app()->instance(WhatsAppChat::class, $chat);

    return $chat;
}

/**
 * A conversation the person wrote to an hour ago, with its message (Meta's id of it, `$wamid`, when the test reads it back).
 *
 * @param  array<model-property<Conversation>, mixed>  $attributes
 */
function writtenTo(array $attributes = [], ?string $wamid = null): Conversation
{
    $conversation = Conversation::factory()->create([
        'phone' => '+528186875767', 'contact_name' => 'Ana López', 'company' => 'Industrias Ejemplo',
        'last_inbound_at' => now()->subHour(), 'last_message_at' => now()->subHour(), 'awaiting_reply' => true, 'unread_count' => 1, ...$attributes,
    ]);
    ConversationMessage::factory()->for($conversation)->create(['body' => 'Hola, ¿cuándo la agendamos?', 'provider_message_id' => $wamid ?? 'wamid.'.fake()->unique()->numerify('########'), 'occurred_at' => now()->subHour()]);

    return $conversation;
}

/** The headers of the screen's own refresh (the poll, a send, older messages): a partial reload of the same page. */
function partialScreen(string $only = 'conversation,messages'): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()), Header::PARTIAL_COMPONENT => 'conversations/index', Header::PARTIAL_ONLY => $only];
}

it('shows the screen only to whoever attends conversations: superadmin and support; anyone else gets a 404, and nobody signed out', function (): void {
    screenChat();
    $conversation = writtenTo();
    $message = ConversationMessage::query()->sole();
    $company = User::factory()->create();
    $routes = [
        ['get', route('conversations.index')],
        ['get', route('conversations.open', $conversation)],
        ['post', route('conversations.start')],
        ['post', route('conversations.read', $conversation)],
        ['post', route('conversations.reply', $conversation)],
        ['post', route('conversations.attach', $conversation)],
        ['post', route('conversations.resume', $conversation)],
        ['post', route('conversations.retry', $message)],
        ['get', route('conversations.file', $message)],
    ];

    foreach ($routes as [$method, $url]) {
        $this->{$method}($url)->assertRedirect(route('login'));
    }

    foreach ($routes as [$method, $url]) {
        $this->actingAs($company)->{$method}($url, [])->assertNotFound();
    }

    $this->actingAs(support())->get(route('conversations.index'))->assertOk();
    $this->actingAs(superadmin())->get(route('conversations.index'))->assertOk();
});

it('lists the conversations, the newest first, with what tells them apart and nothing of Meta', function (): void {
    screenChat();
    $this->freezeSecond();
    $older = writtenTo(['phone' => '+525500000001', 'company' => 'Logística Muestra', 'last_message_at' => now()->subDays(3), 'unread_count' => 0, 'awaiting_reply' => false]);
    $newest = writtenTo();

    $this->actingAs(superadmin())->get(route('conversations.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('conversations/index')
            ->where('filters', ['view' => 'all', 'q' => ''])
            ->where('counts', ['all' => 2, 'unread' => 1, 'unanswered' => 1])
            ->where('inbox.total', 2)
            ->where('inbox.data.0.id', $newest->id)
            ->where('inbox.data.0.company', 'Industrias Ejemplo')
            ->where('inbox.data.0.contact_name', 'Ana López')
            ->where('inbox.data.0.preview', 'Hola, ¿cuándo la agendamos?')
            ->where('inbox.data.0.unread', 1)
            ->where('inbox.data.0.awaiting_reply', true)
            ->where('inbox.data.0.window_open', true)
            ->where('inbox.data.0.closed', false)
            ->where('inbox.data.1.id', $older->id)
            ->where('conversation', null)
            ->where('messages', null)
            ->where('start', null))
        ->assertDontSee('wamid.SECRET')
        ->assertDontSee('+528186875767');
});

it('pages the list 25 at a time and keeps the view and the search in its links, never the conversation open', function (): void {
    screenChat();
    Conversation::factory()->count(26)->create(['company' => 'Acme', 'unread_count' => 1]);
    $shown = Conversation::factory()->create(['unread_count' => 1]);

    $this->actingAs(superadmin())->get(route('conversations.index', ['view' => 'unread', 'q' => 'acme', 'c' => $shown->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('inbox.data', 25)
            ->where('inbox.total', 26)
            ->where('inbox.next_page_url', route('conversations.index', ['view' => 'unread', 'q' => 'acme', 'page' => 2])));
});

it('searches by contact, company or phone, and shows the unread and the unanswered apart', function (string $view, array $filters, int $total): void {
    screenChat();
    writtenTo(['phone' => '+525512345678', 'contact_name' => 'José Pérez', 'company' => 'Aceros del Norte']);
    writtenTo(['phone' => '+525587654321', 'contact_name' => 'Rosa Medina', 'company' => 'Despacho Lira', 'unread_count' => 0]);
    writtenTo(['phone' => '+525511112222', 'contact_name' => 'Luis Mora', 'company' => 'Textiles', 'unread_count' => 0, 'awaiting_reply' => false]);

    $this->actingAs(superadmin())->get(route('conversations.index', ['view' => $view, ...$filters]))
        ->assertInertia(fn (Assert $page) => $page->where('inbox.total', $total)->where('filters.view', $view === 'nonsense' ? 'all' : $view));
})->with([
    'a name without accents' => ['all', ['q' => 'jose perez'], 1],
    'a company' => ['all', ['q' => 'LIRA'], 1],
    'a phone as people write it' => ['all', ['q' => '55 1111 2222'], 1],
    'unread' => ['unread', [], 1],
    'unanswered' => ['unanswered', [], 2],
    'an unknown view is all' => ['nonsense', [], 3],
]);

it('reads the list in a fixed number of queries, however many conversations it holds', function (): void {
    screenChat();
    foreach (range(1, 30) as $index) {
        writtenTo(['phone' => '+52550000'.str_pad((string) $index, 4, '0', STR_PAD_LEFT)]);
    }
    $superadmin = superadmin()->fresh();

    $this->expectsDatabaseQueryCount(7);
    $this->actingAs($superadmin)->get(route('conversations.index'))->assertOk();
});

it('opens the conversation shown before reading its messages: read, in the audit, and with nothing of Meta nor of the disk', function (): void {
    $chat = screenChat();
    $this->freezeSecond();
    $conversation = writtenTo([], 'wamid.SECRET');
    ConversationMessage::factory()->for($conversation)->create([
        'direction' => MessageDirection::Outbound, 'type' => MessageType::Document, 'body' => null, 'status' => MessageStatus::Read,
        'file_disk' => 'local', 'file_path' => $conversation->id.'/stored-name', 'file_name' => 'cotizacion.pdf', 'file_mime' => 'application/pdf',
        'file_size' => 2048, 'provider_message_id' => 'wamid.FILE', 'occurred_at' => now()->subMinutes(30), 'sent_by_user_id' => User::factory()->create()->id,
    ]);
    $user = superadmin();

    $this->actingAs($user)->get(route('conversations.index', ['c' => $conversation->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('conversation.id', $conversation->id)
            ->where('conversation.company', 'Industrias Ejemplo')
            ->where('conversation.unread', 0)
            ->where('conversation.window_minutes_left', 23 * 60)
            ->where('conversation.refusal', null)
            ->where('inbox.data.0.unread', 0)
            ->where('counts.unread', 0)
            ->where('messages.total', 2)
            ->where('messages.data.0.type', 'document')
            ->where('messages.data.0.file.name', 'cotizacion.pdf')
            ->where('messages.data.0.file.size', 2048)
            ->where('messages.data.0.file.url', route('conversations.file', ConversationMessage::query()->where('type', MessageType::Document)->sole(), false))
            ->where('messages.data.1.body', 'Hola, ¿cuándo la agendamos?')
            ->where('messages.data.1.direction', 'inbound'))
        ->assertDontSee('wamid.')
        ->assertDontSee('stored-name');

    expect(AuditEntry::query()->where('event', 'conversation.opened')->count())->toBe(1)
        ->and($chat->read())->toBe(['wamid.SECRET']);
});

it('neither opens nor reads the conversation again on its own refresh: only the read endpoint, when the screen is seen, reads it', function (): void {
    $chat = screenChat();
    $conversation = writtenTo(['unread_count' => 0], 'wamid.SECRET');
    $this->actingAs(superadmin())->get(route('conversations.index', ['c' => $conversation->id]));
    $conversation->forceFill(['unread_count' => 2])->save();

    $this->get(route('conversations.index', ['c' => $conversation->id]), partialScreen())
        ->assertOk()
        ->assertJsonPath('props.conversation.unread', 2);

    expect(AuditEntry::query()->where('event', 'conversation.opened')->count())->toBe(1);

    $this->withHeaders(partialScreen())
        ->from(route('conversations.index', ['c' => $conversation->id]))
        ->followingRedirects()
        ->post(route('conversations.read', $conversation))
        ->assertOk()
        ->assertJsonPath('props.conversation.unread', 0)
        ->assertJsonPath('props.messages.total', 1);

    expect($conversation->refresh()->unread_count)->toBe(0)
        ->and($chat->read())->toBe(['wamid.SECRET'])
        ->and(AuditEntry::query()->where('event', 'conversation.opened')->count())->toBe(1);
});

it('shows the newest 50 messages, and 50 more for each «Ver mensajes anteriores»', function (): void {
    screenChat();
    $conversation = writtenTo();
    ConversationMessage::factory()->for($conversation)->count(120)->create(['occurred_at' => now()->subDays(2)]);
    $this->actingAs(superadmin());

    $this->get(route('conversations.index', ['c' => $conversation->id]))
        ->assertInertia(fn (Assert $page) => $page->has('messages.data', 50)->where('messages.total', 121)->where('messages.data.0.body', 'Hola, ¿cuándo la agendamos?'));

    $this->get(route('conversations.index', ['c' => $conversation->id, 'older' => 2]), partialScreen('messages'))
        ->assertJsonCount(121, 'props.messages.data');

    $this->get(route('conversations.index', ['c' => $conversation->id, 'older' => 500]))
        ->assertInertia(fn (Assert $page) => $page->has('messages.data', 121));
});

it('shows a resume in its words, the reason a send is refused, and why a failed one failed, with «Reintentar» only when it may', function (): void {
    $chat = screenChat();
    $chat->disabledTemplates = ['demo_resume_v1'];
    $conversation = writtenTo(['last_inbound_at' => now()->subDays(2), 'contact_name' => 'Ana', 'company' => 'Acme']);
    ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Outbound, 'type' => MessageType::Template, 'template' => 'demo_followup_v1', 'body' => null, 'status' => MessageStatus::Delivered, 'occurred_at' => now()->subDays(3)]);
    $timedOut = ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Outbound, 'body' => 'Uno', 'status' => MessageStatus::Failed, 'occurred_at' => now()->subMinutes(2)]);
    $timedOut->forceFill(['failure_cause' => FailureCause::TimedOut])->save();
    $limited = ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Outbound, 'body' => 'Dos', 'status' => MessageStatus::Failed, 'occurred_at' => now()->subMinute()]);
    $limited->forceFill(['failure_cause' => FailureCause::RateLimited])->save();

    $this->actingAs(superadmin())->get(route('conversations.index', ['c' => $conversation->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('conversation.window_minutes_left', null)
            ->where('conversation.refusal', 'Pasaron 24 h desde su último mensaje: solo puedes retomar con una plantilla.')
            ->where('conversation.resume.refusal', 'Meta está revisando la plantilla: podrás enviarla cuando la apruebe.')
            ->where('conversation.resume.preview', 'Hola Ana, queremos retomar tu solicitud de demo de Humetría para Acme. ¿Todavía te interesa agendarla?')
            ->where('messages.data.0.body', 'Dos')
            ->where('messages.data.0.failure_cause', 'rate_limited')
            ->where('messages.data.0.retryable', true)
            ->where('messages.data.1.retryable', false)
            ->where('messages.data.3.body', 'Hola Ana, recibimos tu solicitud de demo de Humetría para Acme. ¿Cuándo te gustaría agendarla? Elige una opción o escríbenos aquí.'));
});

it('writes each template preview as Meta holds it', function (string $template): void {
    $definition = app(TemplateRegistry::class)->get($template);

    expect(app(TemplateTexts::class)->of($template, 'Ana', 'Acme'))
        ->toBe(str_replace(['{{nombre}}', '{{empresa}}'], ['Ana', 'Acme'], $definition->body));
})->with(['demo_followup_v1', 'demo_resume_v1']);

it('writes no preview of a template it does not know', function (): void {
    expect(app(TemplateTexts::class)->of('team_new_message_v1', 'Ana', 'Acme'))->toBeNull()
        ->and(app(TemplateTexts::class)->of(null, 'Ana', 'Acme'))->toBeNull();
});

it('says in the list what the last message carries, and when it came', function (array $message, string $preview, Closure $at, string $time): void {
    screenChat();
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-12-02 18:00', 'UTC'));
    $conversation = Conversation::factory()->create(['contact_name' => 'Ana', 'company' => 'Acme', 'last_message_at' => $at()]);
    ConversationMessage::factory()->for($conversation)->create(['occurred_at' => now()->subYears(2), 'body' => 'Antes']);
    ConversationMessage::factory()->for($conversation)->create(['occurred_at' => $at(), ...$message]);

    $this->actingAs(superadmin())->get(route('conversations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('inbox.data.0.preview', $preview)->where('inbox.data.0.time', $time));
})->with([
    'a text, today' => [['body' => 'Hola'], 'Hola', fn () => now()->subHour(), '11:00'],
    'a template, yesterday' => [['type' => MessageType::Template, 'template' => 'demo_resume_v1', 'body' => null], 'Hola Ana, queremos retomar tu solicitud de demo de Humetría para Acme. ¿Todavía te interesa agendarla?', fn () => now()->subDay(), 'Ayer'],
    'an image without caption, this year' => [['type' => MessageType::Image, 'body' => null], 'Imagen', fn () => now()->subDays(5), '27 nov'],
    'an image with its caption' => [['type' => MessageType::Image, 'body' => 'La planta'], 'La planta', fn () => now()->subHour(), '11:00'],
    'a video' => [['type' => MessageType::Video, 'body' => null], 'Video', fn () => now()->subHour(), '11:00'],
    'an audio' => [['type' => MessageType::Audio, 'body' => null], 'Audio', fn () => now()->subHour(), '11:00'],
    'a document, by its name' => [['type' => MessageType::Document, 'body' => null, 'file_name' => 'cotizacion.pdf'], 'cotizacion.pdf', fn () => now()->subHour(), '11:00'],
    'a document without a name' => [['type' => MessageType::Document, 'body' => null, 'file_name' => null], 'Documento', fn () => now()->subHour(), '11:00'],
    'a sticker, another year' => [['type' => MessageType::Unsupported, 'body' => null], 'Mensaje no compatible', fn () => now()->subYear(), '2 dic 2025'],
    'a button' => [['type' => MessageType::Button, 'body' => 'Elegir horario'], 'Elegir horario', fn () => now()->subHour(), '11:00'],
]);

it('offers to start from a demo request without a conversation, with the template it sends and why it cannot yet', function (): void {
    $chat = screenChat();
    $request = DemoRequest::factory()->create(['name' => 'Ana', 'company' => 'Acme', 'whatsapp' => '+525512345678']);

    $this->actingAs(superadmin())->get(route('conversations.index', ['request' => $request->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('conversation', null)
            ->where('start.demo_request_id', $request->id)
            ->where('start.company', 'Acme')
            ->where('start.contact_name', 'Ana')
            ->where('start.preview', 'Hola Ana, recibimos tu solicitud de demo de Humetría para Acme. ¿Cuándo te gustaría agendarla? Elige una opción o escríbenos aquí.')
            ->where('start.refusal', null));

    $chat->optedOut = ['+525512345678'];
    $this->get(route('conversations.index', ['request' => $request->id]))
        ->assertInertia(fn (Assert $page) => $page->where('start.refusal', 'Esta persona pidió no recibir mensajes de WhatsApp.'));

    $conversation = Conversation::factory()->create(['demo_request_id' => $request->id]);
    $this->get(route('conversations.index', ['request' => $request->id]))
        ->assertInertia(fn (Assert $page) => $page->where('start', null)->where('conversation.id', $conversation->id));

    $this->get(route('conversations.index', ['request' => 'not-an-id', 'c' => 'nor-this']))
        ->assertInertia(fn (Assert $page) => $page->where('start', null)->where('conversation', null));
});

it('starts a conversation from a demo request and opens it', function (): void {
    $chat = screenChat();
    $chat->script(SendOutcome::accepted('wamid.START'));
    $request = DemoRequest::factory()->create(['whatsapp' => '+525512345678']);

    $this->actingAs(superadmin())->post(route('conversations.start'), ['demo_request_id' => $request->id])
        ->assertRedirect(route('conversations.index', ['c' => Conversation::query()->sole()->id]));

    expect($chat->sent())->toHaveCount(1);
});

it('says why a start is refused, in the request, and starts nothing', function (): void {
    $chat = screenChat();
    $chat->available = false;
    $request = DemoRequest::factory()->create();

    $this->actingAs(superadmin())->from(route('conversations.index', ['request' => $request->id]))
        ->post(route('conversations.start'), ['demo_request_id' => $request->id])
        ->assertSessionHasErrors(['demo_request_id' => 'WhatsApp está en pausa: por ahora no sale ningún mensaje.']);

    $this->post(route('conversations.start'), ['demo_request_id' => 'nope'])->assertSessionHasErrors('demo_request_id');
    $this->post(route('conversations.start'), ['demo_request_id' => '0b6c8a52-3f0e-4c2a-9a54-0c6a7b3b2f10'])->assertSessionHasErrors('demo_request_id');

    expect(Conversation::query()->count())->toBe(0);
});

it('answers with text up to 4096 characters, and says why it cannot when the window closed, keeping nothing', function (): void {
    $chat = screenChat();
    $chat->script(SendOutcome::accepted('wamid.R'));
    $conversation = writtenTo();
    $this->actingAs(superadmin())->from(route('conversations.index', ['c' => $conversation->id]));

    $this->post(route('conversations.reply', $conversation), ['body' => str_repeat('a', 4097)])->assertSessionHasErrors('body');
    $this->post(route('conversations.reply', $conversation), ['body' => '   '])->assertSessionHasErrors('body');
    $this->post(route('conversations.reply', $conversation), ['body' => str_repeat('a', 4096)])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('conversations.index', ['c' => $conversation->id]));

    $conversation->forceFill(['last_inbound_at' => now()->subDays(2)])->save();
    $this->post(route('conversations.reply', $conversation), ['body' => 'Hola'])
        ->assertSessionHasErrors(['body' => 'Pasaron 24 h desde su último mensaje: solo puedes retomar con una plantilla.']);

    expect($chat->sent())->toHaveCount(1);
});

it('sends a file with its caption up to 1024 characters, and says why it refuses one', function (): void {
    $chat = screenChat();
    $chat->script(SendOutcome::accepted('wamid.F'));
    Storage::fake('local');
    $conversation = writtenTo();
    $pdf = fn (): UploadedFile => UploadedFile::fake()->createWithContent('cotizacion.pdf', "%PDF-1.4\n%âãÏÓ\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");
    $this->actingAs(superadmin())->from(route('conversations.index', ['c' => $conversation->id]));

    $this->post(route('conversations.attach', $conversation), ['file' => $pdf(), 'caption' => str_repeat('a', 1025)])->assertSessionHasErrors('caption');
    $this->post(route('conversations.attach', $conversation), [])->assertSessionHasErrors('file');
    $this->post(route('conversations.attach', $conversation), ['file' => UploadedFile::fake()->createWithContent('nota.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')])
        ->assertSessionHasErrors('file');
    $this->post(route('conversations.attach', $conversation), ['file' => $pdf(), 'caption' => str_repeat('a', 1024)])->assertSessionHasNoErrors();

    expect($chat->sent())->toHaveCount(1)
        ->and(ConversationMessage::query()->where('type', MessageType::Document)->sole()->body)->toBe(str_repeat('a', 1024));
});

it('resumes a conversation, and says why it cannot yet', function (): void {
    $chat = screenChat();
    $chat->script(SendOutcome::accepted('wamid.RES'));
    $conversation = writtenTo(['last_inbound_at' => now()->subDays(4), 'last_template_at' => now()->subDays(4)]);
    $this->actingAs(superadmin())->from(route('conversations.index', ['c' => $conversation->id]));

    $this->post(route('conversations.resume', $conversation))->assertSessionHasNoErrors();
    $this->post(route('conversations.resume', $conversation))->assertSessionHasErrors('resume');

    expect($chat->sent())->toHaveCount(1);
});

it('retries a failed message only when it may, and says why a retry is refused', function (): void {
    $chat = screenChat();
    $chat->script(SendOutcome::accepted('wamid.AGAIN'));
    $conversation = writtenTo();
    $failed = ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Outbound, 'body' => 'Uno', 'status' => MessageStatus::Failed, 'provider_message_id' => null]);
    $failed->forceFill(['failure_cause' => FailureCause::RateLimited])->save();
    $this->actingAs(superadmin())->from(route('conversations.index', ['c' => $conversation->id]));

    $this->post(route('conversations.retry', $failed))->assertSessionHasNoErrors();
    expect($failed->refresh()->status)->toBe(MessageStatus::Sent);

    $failed->forceFill(['status' => MessageStatus::Failed, 'failure_cause' => FailureCause::RateLimited])->save();
    $conversation->forceFill(['last_inbound_at' => now()->subDays(2)])->save();
    $this->post(route('conversations.retry', $failed))->assertSessionHasErrors('retry');
});

it('serves a file only to whoever attends, as its kept type, never sniffed nor kept, shown only when it is an image, an audio or a video', function (string $mime, ?string $name, string $served, string $disposition): void {
    screenChat();
    Storage::fake('local');
    $conversation = writtenTo();
    Storage::disk('local')->put($conversation->id.'/kept', 'bytes');
    $message = ConversationMessage::factory()->for($conversation)->create([
        'type' => MessageType::Document, 'file_disk' => 'local', 'file_path' => $conversation->id.'/kept', 'file_name' => $name, 'file_mime' => $mime,
        'download_status' => DownloadStatus::Downloaded,
    ]);

    $response = $this->actingAs(support())->get(route('conversations.file', $message));

    $response->assertOk()
        ->assertHeader('Content-Type', $served)
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Disposition', $disposition);
    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
})->with([
    'a PDF' => ['application/pdf', 'cotización final.pdf', 'application/pdf', "attachment; filename=\"cotizacion final.pdf\"; filename*=utf-8''cotizaci%C3%B3n%20final.pdf"],
    'a photo' => ['image/jpeg', 'foto.jpg', 'image/jpeg', 'inline; filename=foto.jpg'],
    'a voice note' => ['audio/ogg; codecs=opus', 'nota.ogg', 'audio/ogg', 'inline; filename=nota.ogg'],
    'a page that would run' => ['text/html', 'pagina.html', 'application/octet-stream', 'attachment; filename=pagina.html'],
    'an SVG' => ['image/svg+xml', 'dibujo.svg', 'application/octet-stream', 'attachment; filename=dibujo.svg'],
    'no name at all' => ['application/pdf', null, 'application/pdf', 'attachment; filename=archivo'],
    'a name of emoji only' => ['application/pdf', '📄', 'application/pdf', "attachment; filename=archivo; filename*=utf-8''%F0%9F%93%84"],
    'a name of percent signs only' => ['application/pdf', '%%', 'application/pdf', "attachment; filename=archivo; filename*=utf-8''%25%25"],
    'a name with a percent sign' => ['application/pdf', '100% listo.pdf', 'application/pdf', "attachment; filename=\"100 listo.pdf\"; filename*=utf-8''100%25%20listo.pdf"],
    'a name that breaks the header' => ['application/pdf', "a\"b\r\n/../c.pdf", 'application/pdf', 'attachment; filename=ab..c.pdf'],
]);

it('serves no file that is not on the disk', function (): void {
    screenChat();
    Storage::fake('local');
    $pending = ConversationMessage::factory()->for(writtenTo())->create(['type' => MessageType::Image, 'file_mime' => 'image/jpeg', 'download_status' => DownloadStatus::Pending]);
    $text = ConversationMessage::query()->where('type', MessageType::Text)->sole();

    $this->actingAs(superadmin());
    $this->get(route('conversations.file', $pending))->assertNotFound();
    $this->get(route('conversations.file', $text))->assertNotFound();
});

it('opens a conversation by its own address', function (): void {
    screenChat();
    $conversation = writtenTo();

    $this->actingAs(superadmin())->get(route('conversations.open', $conversation))
        ->assertRedirect(route('conversations.index', ['c' => $conversation->id]));
});

it('shares the count of unread conversations with whoever attends them, after the page, without opening the page again', function (): void {
    screenChat();
    writtenTo();

    $page = $this->actingAs(superadmin())->get(route('demo-requests.index'))->viewData('page');
    expect($page['props'])->not->toHaveKey('conversations')
        ->and($page['deferredProps']['conversations'])->toBe(['conversations']);

    $this->get(route('demo-requests.index'), [...partialScreen('conversations'), Header::PARTIAL_COMPONENT => 'demos/index'])
        ->assertOk()
        ->assertJsonPath('props.conversations', ['unread' => 1])
        ->assertJsonMissingPath('props.counts');
});

it('keeps a conversation readable while WhatsApp is off, saying so instead of calling it a pause', function (): void {
    screenChat()->enabled = false;
    $conversation = writtenTo(['last_inbound_at' => now()->subDays(2)]);

    $this->actingAs(superadmin())->get(route('conversations.index', ['c' => $conversation->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('offered', false)
            ->where('conversation.id', $conversation->id)
            ->where('conversation.refusal', 'WhatsApp no está activo en esta plataforma: la conversación queda para consulta.')
            ->where('conversation.resume', null)
            ->has('messages.data', 1));
});

it('offers no «Reintentar» while WhatsApp is off: nothing could go out again', function (): void {
    screenChat()->enabled = false;
    $conversation = writtenTo();
    $failed = ConversationMessage::factory()->for($conversation)->create(['direction' => MessageDirection::Outbound, 'body' => 'Dos', 'status' => MessageStatus::Failed, 'occurred_at' => now()->subMinute()]);
    $failed->forceFill(['failure_cause' => FailureCause::RateLimited])->save();

    $this->actingAs(superadmin())->get(route('conversations.index', ['c' => $conversation->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('messages.data.0.id', $failed->id)
            ->where('messages.data.0.retryable', false));
});

it('offers no start from a demo request while WhatsApp is off', function (): void {
    screenChat()->enabled = false;
    $request = DemoRequest::factory()->create();

    $this->actingAs(superadmin())->get(route('conversations.index', ['request' => $request->id]))
        ->assertInertia(fn (Assert $page) => $page->where('offered', false)->where('start', null));
});

it('says the function is offered while WhatsApp is on, even paused', function (): void {
    screenChat()->available = false;

    $this->actingAs(superadmin())->get(route('conversations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('offered', true));
});

it('keeps the menu entry while WhatsApp is off only for conversations already held, without promising it before the count', function (): void {
    screenChat()->enabled = false;
    $partial = [...partialScreen('conversations'), Header::PARTIAL_COMPONENT => 'demos/index'];

    $page = $this->actingAs(superadmin())->get(route('demo-requests.index'))->viewData('page');
    expect($page['props'])->not->toHaveKey('conversations')
        ->and($page['deferredProps'])->not->toHaveKey('conversations')
        ->and($page['deferredProps']['conversations-history'])->toBe(['conversations']);

    $none = $this->get(route('demo-requests.index'), $partial)->assertOk()->json('props');
    expect($none)->toHaveKey('conversations')
        ->and($none['conversations'])->toBeNull();

    writtenTo();
    $this->get(route('demo-requests.index'), $partial)->assertOk()->assertJsonPath('props.conversations', ['unread' => 1]);
});

it('answers the count from the shared props only to whoever verified their email, as the pages themselves ask', function (): void {
    screenChat();
    writtenTo();
    $unverified = superadmin();
    $unverified->forceFill(['email_verified_at' => null])->save();

    $this->actingAs($unverified)->get(route('demo-requests.index'), [...partialScreen('conversations'), Header::PARTIAL_COMPONENT => 'demos/index'])
        ->assertRedirect(route('verification.notice'));
});

it('shares nothing of the conversations with anyone who does not attend them', function (): void {
    $tenant = Tenant::factory()->create();

    $page = $this->actingAs(ownerOf($tenant))->get(route('tenant.dashboard', $tenant))->viewData('page');
    expect($page['props'])->not->toHaveKey('conversations')
        ->and($page['deferredProps'] ?? [])->not->toHaveKey('conversations');
});
