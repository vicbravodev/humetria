<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;
use Carbon\CarbonImmutable;

/**
 * «Confirme su semana» in the person's start and in Pendientes, for a company with the registro de jornada: the weeks of theirs
 * that wait for their answer (criterio 5.2; the ones CloseDays opens and SendWeekToConfirm announces), counted, at the newest of
 * them in «Mi semana». The address carries no credential. Marcar itself is the Inicio of the portal's bar.
 */
final readonly class PunchWorkerSection implements WorkerSection
{
    public function __construct(private Companies $companies) {}

    public function for(WorkerIdentity $person): ?WorkerSectionLink
    {
        $company = $this->companies->current();

        if (! $company->allows('attendance')) {
            return null;
        }

        $weeks = WeeklyConfirmation::query()->where('employee_id', $person->employeeId)->where('status', WeekStatus::Pending)
            ->orderByDesc('week_start')->get(['week_start']);
        $newest = $weeks->first()?->week_start;

        return $newest === null ? null : new WorkerSectionLink(
            'attendance',
            'Confirme su semana',
            'Del '.self::day($newest).' al '.self::day($newest->addDays(6)),
            route('attendance.device.week.show', [$company->slug, $newest->toDateString()]),
            $weeks->count(),
        );
    }

    private static function day(CarbonImmutable $date): string
    {
        return $date->settings(['locale' => 'es'])->translatedFormat('j \d\e F');
    }
}
