<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Notifications\Enums\AppPlatform;
use App\Modules\Notifications\Models\AppPushToken;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Keeps where the installed app of a phone receives its notices: one token per key of the phone, the newest replacing the one it
 * had. A shared phone, best effort: a token that another key of the company had passes to whoever registered it last.
 */
final readonly class StoreAppPushToken
{
    public function __construct(private CurrentTenant $tenant) {}

    public function handle(string $employeeId, string $credentialId, AppPlatform $platform, string $token): AppPushToken
    {
        return DB::transaction(function () use ($employeeId, $credentialId, $platform, $token): AppPushToken {
            $replaced = AppPushToken::query()->where('token', $token)->where('credential_id', '!=', $credentialId)->toBase()->delete();

            $saved = AppPushToken::query()->updateOrCreate(
                ['credential_id' => $credentialId],
                ['tenant_id' => $this->tenant->id(), 'employee_id' => $employeeId, 'platform' => $platform, 'token' => $token],
            );

            Log::info('push.app_registered', ['token_id' => $saved->id, 'platform' => $platform->value, 'replaced' => $replaced > 0]);

            return $saved;
        });
    }
}
