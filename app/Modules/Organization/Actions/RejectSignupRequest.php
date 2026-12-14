<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Actions\RecordAudit;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Models\SignupRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * RH rejects a signup request: nobody is added and the person is told nothing. Once: false for a request already decided.
 */
final readonly class RejectSignupRequest
{
    public function __construct(private RecordAudit $audit) {}

    /** @param  int  $by  the RH user who rejects. */
    public function handle(SignupRequest $signup, int $by): bool
    {
        $rejected = DB::transaction(function () use ($signup, $by): bool {
            $changed = SignupRequest::query()->whereKey($signup->id)->where('status', SignupRequestStatus::Pending)
                ->update(['status' => SignupRequestStatus::Rejected, 'decided_by_user_id' => $by, 'decided_at' => CarbonImmutable::now()]);

            if ($changed === 0) {
                return false;
            }

            $this->audit->handle('signup_request.rejected', $signup, ['work_center_id' => $signup->work_center_id]);

            return true;
        });

        if ($rejected) {
            Log::info('signup_request.rejected', ['signup_request_id' => $signup->id]);
        }

        return $rejected;
    }
}
