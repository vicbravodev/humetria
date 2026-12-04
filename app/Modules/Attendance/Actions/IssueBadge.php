<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Support\OwnRecord;
use App\Modules\WorkerAccess\Contracts\WorkerBadges;
use App\Modules\WorkerAccess\Data\IssuedBadge;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * RH issues the badge a person without a phone marks with at the center's tablet (criterio 5.5), or reissues it: the one before
 * stops at once. Never on one's own record (OwnRecord, criterio 5.4). The audit trail keeps ids, never the code: it is shown once.
 */
final readonly class IssueBadge
{
    public const string GONE = 'Esa persona ya no trabaja en la empresa: no se le emite gafete.';

    public function __construct(private WorkerBadges $badges, private OwnRecord $own, private RecordAudit $audit) {}

    /**
     * @throws OwnRecordRefused when it is the badge of the one who issues it
     * @throws InvalidArgumentException when the person is no longer active
     */
    public function handle(string $employeeId, ?int $userId): IssuedBadge
    {
        $issued = DB::transaction(function () use ($employeeId, $userId): IssuedBadge {
            $this->own->check($userId, $employeeId, 'issue_badge');
            $issued = $this->badges->issue($employeeId);

            $this->audit->handle(
                $issued->replacedId === null ? 'attendance.badge_issued' : 'attendance.badge_reissued',
                null,
                ['employee_id' => $employeeId, 'badge_id' => $issued->badgeId, ...($issued->replacedId === null ? [] : ['replaced_badge_id' => $issued->replacedId])],
            );

            return $issued;
        });

        Log::info($issued->replacedId === null ? 'attendance.badge_issued' : 'attendance.badge_reissued', ['employee_id' => $employeeId, 'badge_id' => $issued->badgeId]);

        return $issued;
    }
}
