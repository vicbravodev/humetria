<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Actions\RecordAudit;
use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Models\SignupLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class CloseSignupLink
{
    public function __construct(private RecordAudit $audit) {}

    /**
     * The link takes no one again, for good: its address and its QR stop working, and its center may get a new one. What it
     * already collected stays to be reviewed. Whether it changed: a link already closed is not.
     */
    public function handle(SignupLink $link): bool
    {
        return DB::transaction(function () use ($link): bool {
            $changed = SignupLink::query()->whereKey($link->id)->where('status', '!=', SignupLinkStatus::Closed)->update(['status' => SignupLinkStatus::Closed, 'closed_at' => now()]) === 1;

            if ($changed) {
                $this->audit->handle('signup_link.closed', $link, ['work_center_id' => $link->work_center_id]);
                DB::afterCommit(fn () => Log::info('signup_link.closed', ['signup_link_id' => $link->id]));
            }

            return $changed;
        });
    }
}
