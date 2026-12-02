<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Data\MemberSummary;

/**
 * Separation of duties (criterio 5.4): who decides on a person's record of attendance (resolves their request or dispute,
 * corrects, adds or reviews their marks, sets their schedule) is never that person. A member's own record is that of the active
 * person of the company with their email (at most one: employees_tenant_email_unique). The owner alone, with nobody else
 * who may manage attendance, decides on their own so the company is never stuck, and the audit trail flags it.
 */
final readonly class OwnRecord
{
    private const string PERMISSION = 'manage-attendance';

    public function __construct(private Members $members, private Roster $roster, private RecordAudit $audit) {}

    /**
     * Called inside the decision's transaction, before it writes: the flag is written with it, or neither is. A null user is
     * the system (the demo's schedules), which decides on nobody's record of its own.
     *
     * @param  string  $action  what is decided, as the audit trail names it
     *
     * @throws OwnRecordRefused
     */
    public function check(?int $userId, string $employeeId, string $action): void
    {
        $member = $userId === null ? null : $this->members->find($userId);

        if ($member === null || ! in_array($employeeId, $this->roster->idsByEmail($member->email), true)) {
            return;
        }

        if ($member->role->key !== 'owner' || array_any($this->members->holding(self::PERMISSION), fn (MemberSummary $holder): bool => $holder->userId !== $member->userId)) {
            throw new OwnRecordRefused;
        }

        // Ids only: never a note, a reason nor a time.
        $this->audit->handle('attendance.self_approved', null, ['action' => $action, 'employee_id' => $employeeId]);
    }
}
