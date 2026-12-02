<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Providers;

use App\Models\User;
use Illuminate\Auth\Access\Response as AccessResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** Conversations: the WhatsApp chats the staff holds, from the console, with whoever asked for a demo. */
final class ConversationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Support attends them too; the superadmin passes through Gate::before. Everyone else gets a 404 that reveals nothing.
        Gate::define('attend-conversations', fn (User $user): AccessResponse => $user->isSupport() ? AccessResponse::allow() : AccessResponse::denyAsNotFound());
    }
}
