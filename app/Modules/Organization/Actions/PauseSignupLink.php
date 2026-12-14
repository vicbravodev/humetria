<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Models\SignupLink;
use Illuminate\Support\Facades\Log;

final readonly class PauseSignupLink
{
    /** Whether the link changed: only a link that is open is; any other is left as it is. */
    public function handle(SignupLink $link): bool
    {
        $changed = SignupLink::query()->whereKey($link->id)->where('status', SignupLinkStatus::Open)->update(['status' => SignupLinkStatus::Paused]) === 1;

        if ($changed) {
            Log::info('signup_link.paused', ['signup_link_id' => $link->id]);
        }

        return $changed;
    }
}
