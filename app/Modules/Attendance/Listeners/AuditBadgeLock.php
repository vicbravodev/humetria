<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Listeners;

use App\Actions\RecordAudit;
use App\Modules\WorkerAccess\Events\BadgeLocked;

/** A badge locked by its fifth wrong PIN in a row (criterio 5.5) goes to the audit trail with ids only: never the code nor a PIN. */
final readonly class AuditBadgeLock
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(BadgeLocked $event): void
    {
        $this->audit->handle('attendance.badge_locked', null, ['employee_id' => $event->employeeId, 'badge_id' => $event->badgeId]);
    }
}
