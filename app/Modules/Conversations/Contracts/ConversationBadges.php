<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Contracts;

use App\Modules\Conversations\Data\ConversationBadge;

/** What the other screens of the console show of the conversations: the one of each demo request, and how many wait unread. */
interface ConversationBadges
{
    /**
     * Each request's conversation, in one query: its id and its unread messages, or why one cannot start now (only what holds
     * for every phone: a phone that opted out is told when it is started). While WhatsApp is off a request without a
     * conversation has no badge: nothing is offered.
     *
     * @param  list<string>  $demoRequestIds
     * @return array<string, ConversationBadge> by demo request id: every id given, but those without a conversation while WhatsApp is off
     */
    public function forDemoRequests(array $demoRequestIds): array;

    /** WHATSAPP_ENABLED: on, the menu promises its entry from the start; off, it shows one only for conversations already held. */
    public function offered(): bool;

    /** Whether any conversation exists: their history stays readable while WhatsApp is off. */
    public function held(): bool;

    /** How many conversations have messages nobody of the staff has read: the count of the menu. */
    public function unreadTotal(): int;

    /** Whether this person wants the console, while open, to tell them in the browser when the count goes up: yes by default. */
    public function browserNotices(int $userId): bool;
}
