<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Listeners;

use App\Modules\Attendance\Models\AttendancePersonCenter;
use App\Modules\Organization\Events\EmployeeMoved;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Support\Facades\Log;

/**
 * A person whose base is now one of the centers they could also mark in (criterio 4.2): that center is theirs, so it leaves
 * the list and its slot is free; the rest stay.
 */
final readonly class DropBaseFromVisits
{
    public function __construct(private Companies $companies) {}

    public function handle(EmployeeMoved $event): void
    {
        $this->companies->enter($event->tenantId);
        $dropped = AttendancePersonCenter::query()->where('employee_id', $event->employeeId)->where('work_center_id', $event->toWorkCenterId)->delete();

        if ($dropped > 0) {
            Log::info('attendance.person_center_dropped', ['employee_id' => $event->employeeId, 'work_center_id' => $event->toWorkCenterId]);
        }
    }
}
