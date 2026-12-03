<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Support\OwnRecord;
use App\Modules\WorkerAccess\Contracts\WorkerBadges;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** RH revokes a person's badge in use (criterio 5.5): it stops at once. Never one's own (criterio 5.4). Its id, null when there was none. */
final readonly class RevokeBadge
{
    public function __construct(private WorkerBadges $badges, private OwnRecord $own, private RecordAudit $audit) {}

    /** @throws OwnRecordRefused when it is the badge of the one who revokes it */
    public function handle(string $employeeId, ?int $userId): ?string
    {
        $badgeId = DB::transaction(function () use ($employeeId, $userId): ?string {
            $this->own->check($userId, $employeeId, 'revoke_badge');
            $badgeId = $this->badges->revoke($employeeId);

            if ($badgeId !== null) {
                $this->audit->handle('attendance.badge_revoked', null, ['employee_id' => $employeeId, 'badge_id' => $badgeId]);
            }

            return $badgeId;
        });

        if ($badgeId !== null) {
            Log::info('attendance.badge_revoked', ['employee_id' => $employeeId, 'badge_id' => $badgeId]);
        }

        return $badgeId;
    }
}
