<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Notifications\Models\AppPushToken;
use Illuminate\Support\Facades\Log;

/**
 * Deletes where the installed app of a person of the current company receives its notices: the token of one key of a phone, or
 * every one when no key is given. `$reason` is `unsubscribed` (the app gave it up) or `revoked` (their access was taken away). It
 * touches only the person's own rows, so naming another's key changes nothing and says nothing.
 */
final readonly class ForgetAppPushTokens
{
    /** @return int how many it deleted */
    public function handle(string $employeeId, ?string $credentialId, string $reason): int
    {
        $query = AppPushToken::query()->where('employee_id', $employeeId);

        if ($credentialId !== null) {
            $query->where('credential_id', $credentialId);
        }

        $count = $query->toBase()->delete();

        if ($count > 0) {
            Log::info('push.app_tokens_forgotten', ['count' => $count, 'reason' => $reason]);
        }

        return $count;
    }
}
