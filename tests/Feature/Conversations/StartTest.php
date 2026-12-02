<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Conversations\Enums\SendKind;
use App\Modules\Conversations\Enums\SendRefusal;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Support\SendRules;
use App\Modules\Demos\Contracts\DemoLeads;
use App\Modules\Demos\Enums\DemoStatus;
use App\Modules\Demos\Models\DemoRequest;
use App\Modules\Demos\Support\DemoLeadRegistry;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Support\FakeWhatsAppChat;

mutates(DemoLeadRegistry::class, SendRules::class);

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
