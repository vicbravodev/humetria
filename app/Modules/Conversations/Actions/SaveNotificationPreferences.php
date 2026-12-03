<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Modules\Conversations\Models\StaffNotificationPreference;
use Illuminate\Support\Facades\Log;

/**
 * «Mis avisos»: how a person of the staff hears of a new message; the phone (E.164) only where WhatsApp goes, if any. Without
 * a word on WhatsApp (it is off in this deployment), what it had stays.
 */
final class SaveNotificationPreferences
{
    public function handle(int $userId, bool $email, bool $browser, ?bool $whatsapp, ?string $whatsappPhone): void
    {
        $changed = ['email' => $email, 'browser' => $browser];

        if ($whatsapp !== null) {
            $changed += ['whatsapp' => $whatsapp, 'whatsapp_phone' => $whatsappPhone];
        }

        // One row per person, even when two saves race.
        StaffNotificationPreference::query()->upsert(['user_id' => $userId, ...$changed], ['user_id'], array_keys($changed));

        // Under names the redaction leaves alone: «email» and «whatsapp» are redacted keys.
        Log::info('conversation.notices_saved', ['user_id' => $userId, 'by_email' => $email, 'by_browser' => $browser, 'by_whatsapp' => $whatsapp]);
    }
}
