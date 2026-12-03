<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Conversations\Enums\DownloadStatus;
use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Support\FakeWhatsAppChat;
use Illuminate\Support\Facades\Storage;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

it('shows the empty screen, with the way to start a conversation', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();

    visitPage('conversations/index', '/admin/conversations')
        ->assertSee('Conversaciones')
        ->assertSee('Aún no hay conversaciones');
});

it('shows a conversation open, its messages, a photo the person sent and the box to answer', function (bool $dark, bool $mobile): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    Storage::fake('local');
    signInAsSuperadmin();
    $conversation = Conversation::factory()->create([
        'contact_name' => 'Ana López', 'company' => 'Industrias Ejemplo', 'phone' => '+528112345678',
        'last_inbound_at' => now()->subHour(), 'last_message_at' => now()->subHour(), 'awaiting_reply' => true,
    ]);
    ConversationMessage::factory()->for($conversation)->create([
        'direction' => MessageDirection::Outbound, 'type' => MessageType::Template, 'template' => 'demo_followup_v1', 'body' => null,
        'status' => MessageStatus::Read, 'occurred_at' => now()->subHours(2),
    ]);
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagepng($image);
    Storage::disk('local')->put($conversation->id.'/photo', (string) ob_get_clean());
    ConversationMessage::factory()->for($conversation)->create([
        'type' => MessageType::Image, 'body' => 'Así está la planta.', 'file_disk' => 'local', 'file_path' => $conversation->id.'/photo',
        'file_name' => 'planta.png', 'file_mime' => 'image/png', 'download_status' => DownloadStatus::Downloaded, 'occurred_at' => now()->subHour(),
    ]);

    visitPage('conversations/index', "/admin/conversations?c={$conversation->id}", $dark, $mobile)
        ->assertSee('Industrias Ejemplo')
        ->assertSee('Así está la planta.')
        ->assertSee('recibimos tu solicitud de demo de Humetría para Industrias Ejemplo')
        ->assertSee('Ventana abierta')
        ->assertSee('Enviar mensaje');
})->with($looks);

/**
 * A conversation with Ana, of Industrias Ejemplo, that wrote an hour ago: still inside the 24 h.
 *
 * @param  array<string, mixed>  $attributes
 */
function inboxConversation(array $attributes = []): Conversation
{
    return Conversation::factory()->create([
        'contact_name' => 'Ana López', 'company' => 'Industrias Ejemplo', 'phone' => '+528112345678',
        'last_inbound_at' => now()->subHour(), 'last_message_at' => now()->subHour(), 'awaiting_reply' => true,
        ...$attributes,
    ]);
}

/** A message of the staff that the rate limit stopped: «Reintentar» is offered under it. */
function failedReply(Conversation $conversation): ConversationMessage
{
    $failed = ConversationMessage::factory()->for($conversation)->create([
        'direction' => MessageDirection::Outbound, 'body' => 'Le comparto la propuesta.', 'status' => MessageStatus::Failed,
        'provider_message_id' => null, 'occurred_at' => now()->subMinutes(30),
    ]);
    $failed->forceFill(['failure_cause' => FailureCause::RateLimited])->save();

    return $failed;
}

/** Waits, up to 5 s, until the failed message shows this text under it (the error of its «Reintentar»). */
function failedMessageSays(string $text): string
{
    return "() => new Promise((resolve) => { const start = performance.now(); const check = () => { const item = Array.from(document.querySelectorAll('article li')).find((li) => li.textContent.includes('Le comparto la propuesta.')); if (item?.textContent.includes(".json_encode($text, JSON_UNESCAPED_UNICODE).")) { resolve(true); } else if (performance.now() - start > 5000) { resolve(item?.textContent ?? 'no message'); } else { setTimeout(check, 50); } }; check(); })";
}

it('says why a refused «Reintentar» did not go, under its message, while WhatsApp is paused', function (): void {
    $chat = new FakeWhatsAppChat;
    $chat->available = false;
    app()->instance(WhatsAppChat::class, $chat);
    signInAsSuperadmin();
    $conversation = inboxConversation();
    failedReply($conversation);

    visitPage('conversations/index', "/admin/conversations?c={$conversation->id}")
        ->assertSee('WhatsApp está en pausa')
        ->click('Reintentar')
        ->assertScript(failedMessageSays('WhatsApp está en pausa: por ahora no sale ningún mensaje.'), true)
        ->assertNoJavaScriptErrors();

    expect($chat->sent())->toBe([]);
});

it('says why a refused «Reintentar» did not go, under its message, when the 24 h ran out meanwhile', function (): void {
    $chat = new FakeWhatsAppChat;
    app()->instance(WhatsAppChat::class, $chat);
    signInAsSuperadmin();
    $conversation = inboxConversation();
    failedReply($conversation);

    $page = visitPage('conversations/index', "/admin/conversations?c={$conversation->id}")->assertSee('Enviar mensaje');
    $conversation->forceFill(['last_inbound_at' => now()->subDays(2)])->save();

    $page->click('Reintentar')
        ->assertScript(failedMessageSays('Pasaron 24 h desde su último mensaje: solo puedes retomar con una plantilla.'), true)
        ->assertNoJavaScriptErrors();

    expect($chat->sent())->toBe([]);
});

it('opens «Mis avisos»: turning the browser on asks its permission, and saving does not open the conversation again', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = inboxConversation();

    $page = visitPage('conversations/index', "/admin/conversations?c={$conversation->id}")
        // The browser of the test answers for the person: it counts each time the page asks.
        ->assertScript("() => { window.asked = 0; window.Notification = class { static permission = 'default'; static requestPermission() { window.asked++; return Promise.resolve('granted'); } }; return true; }", true)
        ->click('Mis avisos')
        ->waitForText('Mi celular')
        ->assertSee('Sale uno por conversación hasta que alguien la abra.')
        ->assertSee('Correo')
        ->assertSee('Cada aviso puede tener costo.')
        // axe reads the colors as painted: the card has finished fading in.
        ->assertScript('() => Promise.all(document.getAnimations().map((animation) => animation.finished)).then(() => true)', true);
    accessible($page);

    $page->click('[aria-labelledby="notices-browser"]')
        ->assertScript('() => window.asked', 0)
        ->click('[aria-labelledby="notices-browser"]')
        ->assertScript('() => window.asked', 1)
        ->click('Guardar avisos')
        ->waitForText('Enviar mensaje')
        ->assertDontSee('Mi celular')
        ->assertScript('() => window.asked', 2)
        ->assertNoJavaScriptErrors();

    expect(AuditEntry::query()->where('event', 'conversation.opened')->count())->toBe(1);
});

it('lets a phone go from the list to a conversation and answer it', function (): void {
    $chat = new FakeWhatsAppChat;
    app()->instance(WhatsAppChat::class, $chat);
    signInAsSuperadmin();
    $conversation = inboxConversation();
    ConversationMessage::factory()->for($conversation)->create(['body' => '¿Me pueden llamar mañana?', 'occurred_at' => now()->subHour()]);

    resizeTo(visitPage('conversations/index', '/admin/conversations', mobile: true), 375)
        ->assertSee('¿Me pueden llamar mañana?')
        ->click('Industrias Ejemplo')
        ->waitForText('Enviar mensaje')
        ->assertScript(spilledOut(), '')
        ->type('[aria-label="Escribe un mensaje"]', 'Claro, ¿a qué hora le acomoda?')
        ->click('Enviar mensaje')
        ->waitForText('Claro, ¿a qué hora le acomoda?')
        ->assertValue('[aria-label="Escribe un mensaje"]', '')
        ->click('Volver a conversaciones')
        ->assertScript(eventually("() => document.querySelector('article') === null && document.querySelector('[aria-label=\"Lista de conversaciones\"]').checkVisibility()"), true)
        ->assertNoJavaScriptErrors();

    expect($chat->sent())->toHaveCount(1)
        ->and($chat->sent()[0]['content'])->toBe('Claro, ¿a qué hora le acomoda?');
});

it('keeps what was written on a phone when the 24 h ran out before sending it', function (): void {
    $chat = new FakeWhatsAppChat;
    app()->instance(WhatsAppChat::class, $chat);
    signInAsSuperadmin();
    $conversation = inboxConversation();

    $page = resizeTo(visitPage('conversations/index', "/admin/conversations?c={$conversation->id}", mobile: true), 375)
        ->type('[aria-label="Escribe un mensaje"]', 'Le mando la cotización hoy.');
    $conversation->forceFill(['last_inbound_at' => now()->subDays(2)])->save();

    // The refresh every 4 s may swap the box for «Retomar» before the click: then there is nothing left to send, and what
    // was written must stay all the same.
    $page->assertScript("() => { Array.from(document.querySelectorAll('article button')).find((button) => button.textContent.includes('Enviar mensaje'))?.click(); return true; }", true)
        ->waitForText('solo puedes retomar con una plantilla')
        ->assertValue('[aria-label="Lo que escribiste, sin enviar"]', 'Le mando la cotización hoy.')
        ->assertSee('Retomar conversación')
        ->assertScript(spilledOut(), '')
        ->assertNoJavaScriptErrors();

    expect($chat->sent())->toBe([]);
});

it('shows a conversation whose 24 h ran out, with the template that resumes it', function (bool $dark, bool $mobile): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = inboxConversation(['last_inbound_at' => now()->subDays(4), 'last_message_at' => now()->subDays(4)]);
    ConversationMessage::factory()->for($conversation)->create(['body' => 'Gracias, lo reviso con mi equipo.', 'occurred_at' => now()->subDays(4)]);

    visitPage('conversations/index', "/admin/conversations?c={$conversation->id}", $dark, $mobile)
        ->assertSee('Ventana cerrada')
        ->assertSee('Se enviará esta plantilla:')
        ->assertSee('Retomar conversación');
})->with($looks);

it('loads an audio and a video the person sent, from the console itself, ready to play', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    Storage::fake('local');
    signInAsSuperadmin();
    $conversation = inboxConversation();
    // The WebM fixture: the test server trims the leading NUL bytes of a streamed MP4 (mb_trim in its HTTP driver), which
    // a real server never does; the browser reads the container, whatever type the console declares.
    $film = (string) file_get_contents(base_path('tests/Browser/fixtures/films/film.webm'));

    foreach (['audio' => [MessageType::Audio, 'audio/mp4', 'nota.m4a'], 'video' => [MessageType::Video, 'video/mp4', 'recorrido.mp4']] as $path => [$type, $mime, $name]) {
        Storage::disk('local')->put("{$conversation->id}/{$path}", $film);
        ConversationMessage::factory()->for($conversation)->create([
            'type' => $type, 'body' => null, 'file_disk' => 'local', 'file_path' => "{$conversation->id}/{$path}", 'file_name' => $name,
            'file_mime' => $mime, 'file_size' => strlen($film), 'download_status' => DownloadStatus::Downloaded, 'occurred_at' => now()->subHour(),
        ]);
    }

    visitPage('conversations/index', "/admin/conversations?c={$conversation->id}")
        ->assertScript(<<<'JS'
            () => Promise.all(Array.from(document.querySelectorAll('article audio, article video')).map((media) => new Promise((resolve) => {
                media.muted = true;
                media.addEventListener('loadedmetadata', () => resolve(media.tagName + ' ' + Math.round(media.duration)), { once: true });
                media.addEventListener('error', () => resolve(media.tagName + ' error ' + media.error?.code), { once: true });
                media.load();
            }))).then((loaded) => loaded.sort().join())
            JS, 'AUDIO 27,VIDEO 27')
        ->assertScript(cspViolations(), '[]')
        ->assertNoJavaScriptErrors();
});

it('keeps in view the message that was at the top when the older ones come', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = inboxConversation();

    foreach (range(1, 60) as $number) {
        ConversationMessage::factory()->for($conversation)->create(['body' => "Mensaje número {$number}", 'occurred_at' => now()->subMinutes(120 - $number)]);
    }

    visitPage('conversations/index', "/admin/conversations?c={$conversation->id}")
        ->assertDontSee('Mensaje número 10')
        ->assertScript("() => { const list = document.querySelector('article .overflow-y-auto'); list.scrollTop = 0; return new Promise((resolve) => requestAnimationFrame(() => resolve(true))); }", true)
        ->click('Ver mensajes anteriores')
        ->waitForText('Mensaje número 10')
        ->assertScript(<<<'JS'
            () => {
                const list = document.querySelector('article .overflow-y-auto').getBoundingClientRect();
                const first = Array.from(document.querySelectorAll('article li p')).find((text) => text.textContent === 'Mensaje número 11').getBoundingClientRect();

                return first.top >= list.top && first.bottom <= list.bottom;
            }
            JS, true);
});

it('keeps in view the message that was at the top when a new one arrives before the older ones', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = inboxConversation();

    foreach (range(1, 60) as $number) {
        ConversationMessage::factory()->for($conversation)->create(['body' => "Mensaje número {$number}", 'occurred_at' => now()->subMinutes(120 - $number)]);
    }

    $top = "Array.from(document.querySelectorAll('article li p')).find((text) => text.textContent === 'Mensaje número 12').getBoundingClientRect().top - document.querySelector('article .overflow-y-auto').getBoundingClientRect().top";
    $page = visitPage('conversations/index', "/admin/conversations?c={$conversation->id}")
        // The older ones wait until the test lets them go, so the refresh brings the new message first.
        ->assertScript("() => { const open = XMLHttpRequest.prototype.open; const send = XMLHttpRequest.prototype.send; XMLHttpRequest.prototype.open = function (method, url, ...rest) { this.held = String(url).includes('older='); return open.call(this, method, url, ...rest); }; XMLHttpRequest.prototype.send = function (...args) { if (this.held) { window.release = () => send.apply(this, args); return; } return send.apply(this, args); }; return true; }", true)
        ->assertScript("() => { const list = document.querySelector('article .overflow-y-auto'); list.scrollTop = 0; return new Promise((resolve) => requestAnimationFrame(() => { window.before = {$top}; resolve(true); })); }", true)
        ->click('Ver mensajes anteriores');

    ConversationMessage::factory()->for($conversation)->create(['body' => 'Ya les escribí al correo.', 'occurred_at' => now()]);

    $page->waitForText('Ya les escribí al correo.')
        ->assertScript('() => { window.release(); return true; }', true)
        ->waitForText('Mensaje número 10')
        ->assertScript("() => new Promise((resolve) => requestAnimationFrame(() => resolve(Math.abs(({$top}) - window.before) < 2 || [{$top}, window.before].join())))", true);
});

it('fits the inbox at every width, the list beside the conversation from 1280 px', function (int $width): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = inboxConversation();
    ConversationMessage::factory()->for($conversation)->create(['body' => '¿Me pueden llamar mañana?', 'occurred_at' => now()->subHour()]);

    resizeTo(visitPage('conversations/index', "/admin/conversations?c={$conversation->id}"), $width)
        ->assertScript(spilledOut(), '')
        ->assertScript("() => getComputedStyle(document.querySelector('[aria-label=\"Conversación con Industrias Ejemplo\"]')).display !== 'none'", true);
})->with([768, 1024, 1350, 2000]);

it('stays at the newest message once a photo above it has loaded', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    Storage::fake('local');
    signInAsSuperadmin();
    $conversation = inboxConversation();

    foreach (range(1, 8) as $number) {
        ConversationMessage::factory()->for($conversation)->create(['body' => "Mensaje número {$number}", 'occurred_at' => now()->subMinutes(90 - $number)]);
    }

    $image = imagecreatetruecolor(320, 200);
    ob_start();
    imagepng($image);
    Storage::disk('local')->put($conversation->id.'/photo', (string) ob_get_clean());
    ConversationMessage::factory()->for($conversation)->create([
        'type' => MessageType::Image, 'body' => 'Así está la planta.', 'file_disk' => 'local', 'file_path' => $conversation->id.'/photo',
        'file_name' => 'planta.png', 'file_mime' => 'image/png', 'download_status' => DownloadStatus::Downloaded, 'occurred_at' => now()->subMinutes(30),
    ]);
    ConversationMessage::factory()->for($conversation)->create(['body' => '¿Me pueden llamar mañana?', 'occurred_at' => now()->subMinutes(20)]);

    visitPage('conversations/index', "/admin/conversations?c={$conversation->id}")
        ->assertScript("() => { const photo = document.querySelector('article img'); return photo.complete ? photo.naturalWidth : new Promise((resolve) => photo.addEventListener('load', () => resolve(photo.naturalWidth), { once: true })); }", 320)
        // The photo arrives again only once the list sits at its end, as a slow network brings it.
        ->assertScript(<<<'JS'
            () => new Promise((resolve) => {
                const photo = document.querySelector('article img');
                const source = photo.src;
                const list = document.querySelector('article .overflow-y-auto');
                photo.removeAttribute('src');
                requestAnimationFrame(() => requestAnimationFrame(() => {
                    const before = list.scrollHeight;
                    photo.addEventListener('load', () => requestAnimationFrame(() => resolve(list.scrollHeight > before && list.scrollHeight - list.scrollTop - list.clientHeight < 48)), { once: true });
                    photo.src = source;
                }));
            })
            JS, true)
        ->assertDontSee('Ver lo más nuevo');
});

it('shows every view of the list with its count, without scrolling them, on a desk', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    inboxConversation();

    resizeTo(visitPage('conversations/index', '/admin/conversations'), 1350)
        ->assertScript("() => { const track = document.querySelector('[aria-label=\"Estado de las conversaciones\"]'); return track.scrollWidth <= track.clientWidth; }", true);
});

it('puts «Adjuntar archivo» as a quiet button beside «Enviar mensaje», which stays the main action', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = inboxConversation();

    resizeTo(visitPage('conversations/index', "/admin/conversations?c={$conversation->id}"), 1350)
        ->assertScript(<<<'JS'
            () => {
                const attach = Array.from(document.querySelectorAll('article label')).find((label) => label.textContent.includes('Adjuntar archivo'));
                const send = Array.from(document.querySelectorAll('article button')).find((button) => button.textContent.includes('Enviar mensaje'));
                const [a, s] = [attach.getBoundingClientRect(), send.getBoundingClientRect()];

                return [Math.round(a.top) === Math.round(s.top), a.width < s.width * 2, getComputedStyle(attach).backgroundColor === getComputedStyle(send).backgroundColor].join();
            }
            JS, 'true,true,false');
});

it('keeps «Enviar mensaje» at the right edge of the box on a phone', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = inboxConversation();

    resizeTo(visitPage('conversations/index', "/admin/conversations?c={$conversation->id}", mobile: true), 375)
        ->assertScript(<<<'JS'
            () => {
                const box = document.querySelector('[aria-label="Escribe un mensaje"]').getBoundingClientRect();
                const send = Array.from(document.querySelectorAll('article button')).find((button) => button.textContent.includes('Enviar mensaje')).getBoundingClientRect();

                return Math.round(send.right) === Math.round(box.right);
            }
            JS, true);
});

it('opens «Mis avisos» inside the screen of a phone, with room at both sides', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();

    resizeTo(visitPage('conversations/index', '/admin/conversations', mobile: true), 375)
        ->click('Mis avisos')
        ->waitForText('Mi celular')
        ->assertScript('() => Promise.all(document.getAnimations().map((animation) => animation.finished)).then(() => true)', true)
        ->assertScript("() => { const card = document.querySelector('[data-slot=\"popover-content\"]').getBoundingClientRect(); return card.left >= 16 && card.right <= window.innerWidth - 16; }", true);
});

/**
 * Whether each of these parts of the conversation is seen whole: inside every box that clips or scrolls it (the list of
 * messages, the conversation's card), under the top bar and above the tab bar. With `$scroll`, each may first be scrolled
 * into view, as a person would: by the page or a box that scrolls, never by one that only clips. Without it, they must
 * all be seen as the page opens, the page not scrolled. «ok», or what is not seen and where.
 * A message is named by its text and counts as its whole bubble.
 */
function seenOnPhone(bool $scroll, string ...$parts): string
{
    $wanted = json_encode($parts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $scrolls = $scroll ? 'true' : 'false';

    return <<<JS
        async () => {
            const frame = () => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
            const find = (text) => {
                const element = Array.from(document.querySelectorAll('article p, article button, article textarea, article label')).filter((candidate) => candidate.textContent.trim() === text || candidate.getAttribute('aria-label') === text).at(-1);
                return element?.closest('li') ?? element;
            };
            const seen = (element) => {
                const box = element.getBoundingClientRect();
                let top = document.querySelector('[data-slot="app-topbar"]')?.getBoundingClientRect().bottom ?? 0;
                const bar = document.querySelector('nav[aria-label="Menú principal"]');
                let bottom = bar?.checkVisibility() ? bar.getBoundingClientRect().top : window.innerHeight;
                let left = 0;
                let right = window.innerWidth;
                for (let parent = element.parentElement; parent && parent !== document.body; parent = parent.parentElement) {
                    const style = getComputedStyle(parent);
                    if (style.overflowX !== 'visible' || style.overflowY !== 'visible') {
                        const clip = parent.getBoundingClientRect();
                        top = Math.max(top, clip.top); bottom = Math.min(bottom, clip.bottom); left = Math.max(left, clip.left); right = Math.min(right, clip.right);
                    }
                }
                return box.height > 0 && box.top >= top - 1 && box.bottom <= bottom + 1 && box.left >= left - 1 && box.right <= right + 1 || [Math.round(box.top), Math.round(box.bottom), Math.round(top), Math.round(bottom)].join();
            };
            // A person scrolls the page and the boxes that scroll; a box that only clips cannot be scrolled by hand.
            const scrolledByScript = (element) => {
                for (let parent = element.parentElement; parent && parent !== document.body; parent = parent.parentElement) {
                    const style = getComputedStyle(parent);
                    const clips = (overflow) => overflow === 'hidden' || overflow === 'clip';
                    if ((clips(style.overflowY) && parent.scrollTop !== 0) || (clips(style.overflowX) && parent.scrollLeft !== 0)) return true;
                }
                return false;
            };
            const unseen = {};
            if (!{$scrolls} && window.scrollY !== 0) return JSON.stringify({ page: 'scrolled ' + window.scrollY });
            for (const text of {$wanted}) {
                const element = find(text);
                if (element === undefined) { unseen[text] = 'missing'; continue; }
                if ({$scrolls}) { element.scrollIntoView({ block: 'nearest' }); await frame(); }
                if ({$scrolls} && scrolledByScript(element)) { unseen[text] = 'only by scrolling a box that clips'; continue; }
                const result = seen(element);
                if (result !== true) unseen[text] = result;
            }
            return Object.keys(unseen).length === 0 ? 'ok' : JSON.stringify(unseen);
        }
        JS;
}

/**
 * Ana's conversation with enough messages to scroll its list, the newest a question.
 *
 * @param  array<string, mixed>  $attributes
 */
function longConversation(array $attributes = []): Conversation
{
    $conversation = inboxConversation($attributes);

    foreach (range(1, 14) as $number) {
        ConversationMessage::factory()->for($conversation)->create([
            'direction' => $number % 2 === 0 ? MessageDirection::Outbound : MessageDirection::Inbound, 'status' => MessageStatus::Read,
            'body' => "Mensaje número {$number}", 'occurred_at' => now()->subMinutes(120 - $number),
        ]);
    }

    ConversationMessage::factory()->for($conversation)->create(['body' => '¿Me pueden llamar mañana?', 'occurred_at' => now()->subMinutes(20)]);

    return $conversation;
}

it('lets the keyboard scroll a conversation too long for its box', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = longConversation();

    visitPage('conversations/index', "/admin/conversations?c={$conversation->id}")
        ->assertScript("() => { const list = document.querySelector('[aria-label=\"Mensajes\"]'); return list.tabIndex === 0 && list.scrollHeight > list.clientHeight; }", true);
});

it('shows on a phone the newest message and the box to answer as the conversation opens, above the tab bar', function (int $height): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = longConversation();

    resizeTo(visitPage('conversations/index', "/admin/conversations?c={$conversation->id}", mobile: true), 375, $height)
        ->assertScript(seenOnPhone(false, '¿Me pueden llamar mañana?', 'Escribe un mensaje', 'Enviar mensaje', 'Adjuntar archivo'), 'ok');
})->with([812, 667]);

it('shows on a phone the newest message once the 24 h ran out, and «Retomar conversación» without scrolling on a tall one', function (int $height, bool $scroll): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = longConversation(['last_inbound_at' => now()->subDays(4)]);

    resizeTo(visitPage('conversations/index', "/admin/conversations?c={$conversation->id}", mobile: true), 375, $height)
        ->assertScript(seenOnPhone(false, '¿Me pueden llamar mañana?'), 'ok')
        ->assertScript(seenOnPhone($scroll, 'Retomar conversación', '¿Me pueden llamar mañana?'), 'ok');
})->with(['375x812, all at once' => [812, false], '375x667, «Retomar» by scrolling' => [667, true]]);

it('keeps within reach on a phone what was written when the 24 h ran out, the newest message and «Retomar conversación»', function (int $height): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = longConversation();

    $page = resizeTo(visitPage('conversations/index', "/admin/conversations?c={$conversation->id}", mobile: true), 375, $height)
        ->type('[aria-label="Escribe un mensaje"]', 'Le mando la cotización hoy, con el desglose por planta y los plazos de la Guía III.');
    $conversation->forceFill(['last_inbound_at' => now()->subDays(2)])->save();

    $page->assertScript("() => { Array.from(document.querySelectorAll('article button')).find((button) => button.textContent.includes('Enviar mensaje'))?.click(); return true; }", true)
        ->waitForText('solo puedes retomar con una plantilla')
        ->assertScript(seenOnPhone(false, '¿Me pueden llamar mañana?'), 'ok')
        ->assertScript(seenOnPhone(true, 'Lo que escribiste, sin enviar', 'Retomar conversación', '¿Me pueden llamar mañana?'), 'ok');
})->with([812, 667]);

it('opens a phone held sideways at the newest message, with everything within reach', function (int $width, int $height): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = longConversation();

    resizeTo(visitPage('conversations/index', "/admin/conversations?c={$conversation->id}", mobile: true), $width, $height)
        ->assertScript("() => { const list = document.querySelector('[aria-label=\"Mensajes\"]'); return window.scrollY === 0 && list.scrollHeight - list.scrollTop - list.clientHeight <= 1; }", true)
        ->assertScript(seenOnPhone(true, '¿Me pueden llamar mañana?', 'Escribe un mensaje', 'Adjuntar archivo', 'Enviar mensaje'), 'ok');
})->with([[667, 375], [844, 390]]);

it('keeps «Mis avisos» on the list of a phone', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    longConversation();

    resizeTo(visitPage('conversations/index', '/admin/conversations', mobile: true), 375, 667)
        ->assertScript("() => Array.from(document.querySelectorAll('button')).find((button) => button.textContent.includes('Mis avisos'))?.checkVisibility() ?? false", true);
});

it('lines «Reintentar» up with the reason and the time above it, at the right of the failed message', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = inboxConversation();
    failedReply($conversation);

    visitPage('conversations/index', "/admin/conversations?c={$conversation->id}")
        ->assertScript(<<<'JS'
            () => {
                const item = Array.from(document.querySelectorAll('article li')).find((li) => li.textContent.includes('Le comparto la propuesta.'));
                const words = (element) => { const range = document.createRange(); range.selectNodeContents(element); return Math.round(range.getBoundingClientRect().right); };
                const retry = Array.from(item.querySelectorAll('button')).find((button) => button.textContent.includes('Reintentar'));
                const reason = Array.from(item.querySelectorAll('span')).find((span) => span.textContent.startsWith('No se envió'));

                return Math.abs(words(retry) - words(reason)) <= 1 || [words(retry), words(reason)].join();
            }
            JS, true);
});

it('fits the search and a file of the conversation between 1024 and 1279 px', function (int $width): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    Storage::fake('local');
    signInAsSuperadmin();
    $conversation = inboxConversation();
    Storage::disk('local')->put($conversation->id.'/doc', 'pdf');
    ConversationMessage::factory()->for($conversation)->create([
        'direction' => MessageDirection::Outbound, 'type' => MessageType::Document, 'body' => 'Le comparto la propuesta.', 'file_disk' => 'local',
        'file_path' => $conversation->id.'/doc', 'file_name' => 'Propuesta Humetría.pdf', 'file_mime' => 'application/pdf', 'file_size' => 482_000,
        'status' => MessageStatus::Delivered, 'occurred_at' => now()->subMinutes(10),
    ]);

    $page = resizeTo(visitPage('conversations/index', "/admin/conversations?c={$conversation->id}"), $width)
        ->assertScript(<<<'JS'
            () => {
                const file = Array.from(document.querySelectorAll('article a[download] span span')).map((span) => span.getBoundingClientRect().height < 2 * parseFloat(getComputedStyle(span).lineHeight) && span.scrollWidth <= span.clientWidth);

                return file.length === 2 && file.every(Boolean) || JSON.stringify(file);
            }
            JS, true);

    $page->click('Volver a conversaciones')
        ->assertScript(eventually("() => document.querySelector('article') === null"), true)
        ->assertScript(<<<'JS'
            () => {
                const input = document.querySelector('[aria-label="Buscar empresa, contacto o teléfono"]');
                const style = getComputedStyle(input);
                const context = document.createElement('canvas').getContext('2d');
                context.font = style.font;

                return context.measureText(input.placeholder).width <= input.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            }
            JS, true);
})->with([1024, 1279]);

it('stays at the newest message when the window gets shorter', function (): void {
    app()->instance(WhatsAppChat::class, new FakeWhatsAppChat);
    signInAsSuperadmin();
    $conversation = longConversation();

    resizeTo(resizeTo(visitPage('conversations/index', "/admin/conversations?c={$conversation->id}", mobile: true), 375, 812), 375, 600)
        ->assertScript("() => new Promise((resolve) => requestAnimationFrame(() => { const list = document.querySelector('article .overflow-y-auto'); resolve(list.scrollHeight - list.scrollTop - list.clientHeight < 48); }))", true);
});
