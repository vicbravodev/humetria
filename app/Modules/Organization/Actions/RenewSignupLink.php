<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Models\SignupLink;
use Illuminate\Support\Facades\Log;

final readonly class RenewSignupLink
{
    /**
     * Fourteen more days from now, with the same address, so the posters already up keep working; paused stays paused.
     * Whether it changed: a closed link is not renewed.
     */
    public function handle(SignupLink $link): bool
    {
        $changed = SignupLink::query()->whereKey($link->id)->where('status', '!=', SignupLinkStatus::Closed)->update(['expires_at' => now()->addDays(CreateSignupLink::DAYS)]) === 1;

        if ($changed) {
            Log::info('signup_link.renewed', ['signup_link_id' => $link->id]);
        }

        return $changed;
    }
}
