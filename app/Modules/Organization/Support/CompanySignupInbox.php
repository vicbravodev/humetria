<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Modules\Organization\Contracts\SignupInbox;
use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;

final readonly class CompanySignupInbox implements SignupInbox
{
    public function waiting(): int
    {
        return SignupRequest::query()->awaitingReview()->count();
    }

    public function openLinks(): int
    {
        return SignupLink::query()->where('status', SignupLinkStatus::Open)->where('expires_at', '>', now())->count();
    }
}
