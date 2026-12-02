<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Modules\Conversations\Models\StaffNotificationPreference;
use Illuminate\Support\Facades\Log;

/** «Mis avisos»: how a person of the staff hears of a new message; the phone (E.164) only where WhatsApp goes, if any. */
final class SaveNotificationPreferences
{
    public function handle(int $userId, bool $email, bool $browser, bool $whatsapp, ?string $whatsappPhone): void
    {
        // One row per person, even when two saves race.
        StaffNotificationPreference::query()->upsert(
            ['user_id' => $userId, 'email' => $email, 'browser' => $browser, 'whatsapp' => $whatsapp, 'whatsapp_phone' => $whatsappPhone],
            ['user_id'],
            ['email', 'browser', 'whatsapp', 'whatsapp_phone'],
        );

        Log::info('conversation.notices_saved', ['user_id' => $userId, 'email' => $email, 'browser' => $browser, 'whatsapp' => $whatsapp]);
    }
}
