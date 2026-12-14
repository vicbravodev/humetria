<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Actions\RecordAudit;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Models\SignupRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** RH rejects several signup requests at once; nobody is told. One already decided is left as it is, and counted. */
final readonly class RejectSignupRequests
{
    public function __construct(private RecordAudit $audit) {}

    /**
     * @param  list<string>  $ids
     * @param  int  $by  the RH user who rejects.
     * @return array{rejected: int, skipped: int}
     */
    public function handle(array $ids, int $by): array
    {
        $rejected = DB::transaction(function () use ($ids, $by): int {
            $waiting = SignupRequest::query()->whereKey($ids)->where('status', SignupRequestStatus::Pending)->orderBy('id')->lockForUpdate()->get();

            foreach ($waiting as $signup) {
                $signup->update(['status' => SignupRequestStatus::Rejected, 'decided_by_user_id' => $by, 'decided_at' => CarbonImmutable::now()]);
                $this->audit->handle('signup_request.rejected', $signup, ['work_center_id' => $signup->work_center_id]);
            }

            return $waiting->count();
        });

        $done = ['rejected' => $rejected, 'skipped' => count($ids) - $rejected];
        Log::info('signup_request.rejected_many', $done);

        return $done;
    }
}
