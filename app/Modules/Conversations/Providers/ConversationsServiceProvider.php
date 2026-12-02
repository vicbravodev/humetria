<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Providers;

use App\Models\User;
use App\Modules\Conversations\Contracts\ConversationBadges;
use App\Modules\Conversations\Support\ConversationBadgeReader;
use App\Modules\Conversations\Support\ConversationChatInbox;
use App\Modules\Messaging\Contracts\ChatInbox;
use Illuminate\Auth\Access\Response as AccessResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** Conversations: the WhatsApp chats the staff holds, from the console, with whoever asked for a demo. */
final class ConversationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Messaging binds a null inbox with bindIf: this one replaces it whichever provider registers first.
        $this->app->bind(ChatInbox::class, ConversationChatInbox::class);
        $this->app->bind(ConversationBadges::class, ConversationBadgeReader::class);
    }

    public function boot(): void
    {
        // Support attends them too; the superadmin passes through Gate::before. Everyone else gets a 404 that reveals nothing.
        Gate::define('attend-conversations', fn (User $user): AccessResponse => $user->isSupport() ? AccessResponse::allow() : AccessResponse::denyAsNotFound());
    }
}
