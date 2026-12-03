<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Support\OwnRecord;
use App\Modules\WorkerAccess\Contracts\WorkerBadges;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * RH clears the PIN of a person's badge, its tries and its lock (criterio 5.5): the person chooses another at the tablet. RH
 * never sets it. Never one's own (criterio 5.4). The badge's id, null when there was none.
 */
final readonly class ClearBadgePin
{
    public function __construct(private WorkerBadges $badges, private OwnRecord $own, private RecordAudit $audit) {}

    /** @throws OwnRecordRefused when it is the badge of the one who clears it */
    public function handle(string $employeeId, ?int $userId): ?string
    {
        $badgeId = DB::transaction(function () use ($employeeId, $userId): ?string {
            $this->own->check($userId, $employeeId, 'clear_badge_pin');
            $badgeId = $this->badges->clearPin($employeeId);

            if ($badgeId !== null) {
                $this->audit->handle('attendance.badge_pin_cleared', null, ['employee_id' => $employeeId, 'badge_id' => $badgeId]);
            }

            return $badgeId;
        });

        if ($badgeId !== null) {
            Log::info('attendance.badge_pin_cleared', ['employee_id' => $employeeId, 'badge_id' => $badgeId]);
        }

        return $badgeId;
    }
}
