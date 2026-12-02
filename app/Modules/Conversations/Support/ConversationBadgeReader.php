<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Support;

use App\Modules\Conversations\Contracts\ConversationBadges;
use App\Modules\Conversations\Data\ConversationBadge;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\StaffNotificationPreference;

final readonly class ConversationBadgeReader implements ConversationBadges
{
    public function __construct(private SendRules $rules) {}

    public function forDemoRequests(array $demoRequestIds): array
    {
        if ($demoRequestIds === []) {
            return [];
        }

        $conversations = Conversation::query()->whereIn('demo_request_id', $demoRequestIds)->get(['id', 'demo_request_id', 'unread_count'])->keyBy('demo_request_id');
        // Asked once, and only when some request has no conversation to open. In production it costs one query more than the
        // tests count with the fake chat: the pause lookup (8 on the demo console, not 7).
        $offered = $this->rules->offered();
        $refusal = $offered && count($conversations) < count($demoRequestIds) ? $this->rules->refusalToOffer()?->label() : null;
        $badges = [];

        foreach ($demoRequestIds as $id) {
            $conversation = $conversations->get($id);

            // While WhatsApp is off a request without a conversation is offered nothing: no badge at all.
            if ($conversation === null && ! $offered) {
                continue;
            }

            $badges[$id] = $conversation === null
                ? new ConversationBadge(null, 0, $refusal)
                : new ConversationBadge($conversation->id, $conversation->unread_count, null);
        }

        return $badges;
    }

    public function offered(): bool
    {
        return $this->rules->offered();
    }

    public function held(): bool
    {
        return Conversation::query()->exists();
    }

    public function unreadTotal(): int
    {
        return Conversation::query()->where('unread_count', '>', 0)->count();
    }

    public function browserNotices(int $userId): bool
    {
        // Without a row, the default: on.
        return ! StaffNotificationPreference::query()->where('user_id', $userId)->where('browser', false)->exists();
    }
}
