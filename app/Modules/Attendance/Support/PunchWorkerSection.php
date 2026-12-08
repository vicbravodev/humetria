<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;
use Carbon\CarbonImmutable;

/**
 * «Marcar» in the person's start, for a company with the registro de jornada: the screen of Marcar of the company (`/me/{slug}/punch`),
 * whose address carries no credential (each mark asks for its own signature and the agreement). It counts the week that waits
 * for the person: the last one that is over, which they marked and have neither confirmed nor disputed (criterio 5.2).
 */
final readonly class PunchWorkerSection implements WorkerSection
{
    public function __construct(private Companies $companies, private Roster $roster, private Timezones $timezones) {}

    public function for(WorkerIdentity $person): ?WorkerSectionLink
    {
        $company = $this->companies->current();

        if (! $company->allows('attendance')) {
            return null;
        }

        return new WorkerSectionLink('attendance', 'Marcar', 'Su entrada y su salida', route('attendance.device.punch.show', $company->slug), $this->weekWaiting($person->employeeId) ? 1 : null);
    }

    /** Two queries at most: the marks of the last week over, in the zone of the person's center, and its answer. */
    private function weekWaiting(string $employeeId): bool
    {
        $center = $this->roster->find($employeeId)?->workCenterId;
        $timezone = $center === null ? $this->timezones->forTenant() : $this->timezones->forCenter($center);
        $week = WeekPeriod::containing(CarbonImmutable::now()->subWeek(), $timezone);

        $marked = AttendanceMark::query()->where('employee_id', $employeeId)
            ->where('marked_at', '>=', $week->startUtc())->where('marked_at', '<', $week->nextStartUtc())->exists();

        return $marked && ! WeeklyConfirmation::query()->where('employee_id', $employeeId)->where('week_start', $week->start()->toDateString())
            ->where('status', '!=', WeekStatus::Pending)->exists();
    }
}
