<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Conversations\Enums\DownloadStatus;
use App\Modules\Conversations\Enums\MessageDirection;
use App\Modules\Conversations\Enums\MessageStatus;
use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Models\StaffNotificationPreference;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

it('keeps the 24-hour window open up to its last second and closes it at 24 hours', function (): void {
    $now = Carbon::parse('2026-12-02 18:00:00', 'UTC');

    expect(Conversation::factory()->make(['last_inbound_at' => $now->copy()->subDay()->addSecond()])->windowOpen($now))->toBeTrue()
        ->and(Conversation::factory()->make(['last_inbound_at' => $now->copy()->subDay()])->windowOpen($now))->toBeFalse()
        ->and(Conversation::factory()->make(['last_inbound_at' => null])->windowOpen($now))->toBeFalse();
});

it('lets the database refuse a second conversation for the same phone', function (): void {
    Conversation::factory()->create(['phone' => '+525512345678']);

    expect(fn () => Conversation::factory()->create(['phone' => '+525512345678']))->toThrow(UniqueConstraintViolationException::class);
});

it('lets the database refuse a phone that is not E.164', function (): void {
    expect(fn () => Conversation::factory()->create(['phone' => '5512345678']))->toThrow(QueryException::class, 'conversations_phone_e164');
});

it('lets the database refuse WhatsApp notices without a phone to send them to', function (): void {
    expect(fn () => StaffNotificationPreference::factory()->create(['whatsapp' => true, 'whatsapp_phone' => null]))
        ->toThrow(QueryException::class, 'staff_notification_preferences_whatsapp_needs_phone');
});

it('lets only the superadmin and support attend conversations, and hides them from everyone else', function (): void {
    expect(Gate::forUser(superadmin())->allows('attend-conversations'))->toBeTrue()
        ->and(Gate::forUser(support())->allows('attend-conversations'))->toBeTrue();

    $denied = Gate::forUser(User::factory()->create())->inspect('attend-conversations');

    expect($denied->allowed())->toBeFalse()
        ->and($denied->status())->toBe(404);
});

it('keeps a message with its enums and lets it go with its conversation', function (): void {
    $message = ConversationMessage::factory()->create(['type' => MessageType::Image, 'download_status' => DownloadStatus::Pending])->refresh();

    expect($message->type)->toBe(MessageType::Image)
        ->and($message->direction)->toBe(MessageDirection::Inbound)
        ->and($message->status)->toBe(MessageStatus::Delivered)
        ->and($message->download_status)->toBe(DownloadStatus::Pending)
        ->and($message->automatic)->toBeFalse();

    $message->conversation->delete();

    expect(ConversationMessage::query()->count())->toBe(0);
});

it('lets the database refuse the same Meta message id twice', function (): void {
    ConversationMessage::factory()->create(['provider_message_id' => 'wamid.same']);

    expect(fn () => ConversationMessage::factory()->create(['provider_message_id' => 'wamid.same']))->toThrow(UniqueConstraintViolationException::class);
});

it('starts the staff with email and browser notices on and WhatsApp off', function (): void {
    $preference = StaffNotificationPreference::factory()->create()->refresh();

    expect($preference->email)->toBeTrue()
        ->and($preference->browser)->toBeTrue()
        ->and($preference->whatsapp)->toBeFalse()
        ->and($preference->whatsapp_phone)->toBeNull();
});
