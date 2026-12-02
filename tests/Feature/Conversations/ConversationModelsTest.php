<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Conversations\Models\Conversation;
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
