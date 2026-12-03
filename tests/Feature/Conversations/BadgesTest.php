<?php

declare(strict_types=1);

use App\Modules\Conversations\Contracts\ConversationBadges;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Support\ConversationBadgeReader;
use App\Modules\Conversations\Support\SendRules;
use App\Modules\Demos\Models\DemoRequest;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Support\FakeWhatsAppChat;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

mutates(ConversationBadgeReader::class, SendRules::class);

function badgeChat(): FakeWhatsAppChat
{
    $chat = new FakeWhatsAppChat;
    app()->instance(WhatsAppChat::class, $chat);

    return $chat;
}

it('tells each demo request whether it has a conversation, how much of it is unread and why one cannot start', function (): void {
    $chat = badgeChat();
    $withChat = DemoRequest::factory()->create();
    $without = DemoRequest::factory()->create();
    $conversation = Conversation::factory()->create(['demo_request_id' => $withChat->id, 'unread_count' => 3]);
    Conversation::factory()->create(['unread_count' => 2]);
    Conversation::factory()->create(['unread_count' => 0]);
    $badges = app(ConversationBadges::class);

    $read = $badges->forDemoRequests([$withChat->id, $without->id]);

    expect($read[$withChat->id]->conversationId)->toBe($conversation->id)
        ->and($read[$withChat->id]->unread)->toBe(3)
        ->and($read[$withChat->id]->refusal)->toBeNull()
        ->and($read[$without->id]->conversationId)->toBeNull()
        ->and($read[$without->id]->unread)->toBe(0)
        ->and($read[$without->id]->refusal)->toBeNull()
        ->and($badges->unreadTotal())->toBe(2)
        ->and($badges->forDemoRequests([]))->toBe([]);

    $chat->disabledTemplates = ['demo_followup_v1'];
    expect($badges->forDemoRequests([$without->id])[$without->id]->refusal)->toBe('Meta está revisando la plantilla: podrás enviarla cuando la apruebe.');

    $chat->available = false;
    expect($badges->forDemoRequests([$without->id])[$without->id]->refusal)->toBe('WhatsApp está en pausa: por ahora no sale ningún mensaje.');
});

it('offers no start while WhatsApp is off, and still opens the conversation a request already has, in one query', function (): void {
    badgeChat()->enabled = false;
    $withChat = DemoRequest::factory()->create();
    $without = DemoRequest::factory()->create();
    $conversation = Conversation::factory()->create(['demo_request_id' => $withChat->id, 'unread_count' => 1]);

    DB::enableQueryLog();
    $read = app(ConversationBadges::class)->forDemoRequests([$withChat->id, $without->id]);

    expect(DB::getQueryLog())->toHaveCount(1)
        ->and($read)->toHaveKeys([$withChat->id])->not->toHaveKey($without->id)
        ->and($read[$withChat->id]->toArray())->toBe(['id' => $conversation->id, 'unread' => 1, 'refusal' => null]);
});

it('puts the conversation of each request of the page in the demo console, in one more query', function (): void {
    badgeChat();
    DemoRequest::factory()->count(29)->sequence(fn ($sequence) => ['whatsapp' => '+5255000000'.str_pad((string) $sequence->index, 2, '0', STR_PAD_LEFT)])->create();
    $newest = DemoRequest::factory()->create(['created_at' => now()->addMinute()]);
    $conversation = Conversation::factory()->create(['demo_request_id' => $newest->id, 'unread_count' => 2]);
    $superadmin = superadmin()->fresh();

    $this->expectsDatabaseQueryCount(7);
    $chats = collect($this->actingAs($superadmin)->get(route('demo-requests.index'))->viewData('page')['props']['chats']);

    expect($chats)->toHaveCount(25)
        ->and($chats[$newest->id])->toBe(['id' => $conversation->id, 'unread' => 2, 'refusal' => null])
        ->and($chats->except([$newest->id])->first())->toBe(['id' => null, 'unread' => 0, 'refusal' => null]);
});

it('puts the conversation of each card of the funnel in the demo console', function (): void {
    badgeChat();
    $request = DemoRequest::factory()->create();
    Conversation::factory()->create(['demo_request_id' => $request->id, 'unread_count' => 1]);

    $this->actingAs(superadmin())->get(route('demo-requests.index', ['view' => 'board']))
        ->assertInertia(fn (Assert $page) => $page->where("chats.{$request->id}.unread", 1));
});
