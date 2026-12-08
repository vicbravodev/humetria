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
 * «Confirme su semana» in the person's start and in Pendientes, for a company with the registro de jornada: the weeks of theirs
 * that wait for their answer (criterio 5.2; the ones CloseDays opens and SendWeekToConfirm announces, and the last one that is
 * over, in the zone of their center, which they marked and have neither confirmed nor disputed), counted, at the newest of
 * them in «Mi semana». While none waits, «Marcar» at its screen, counting nothing: the Inicio of the portal's bar, which the web
 * never lists (elsewhere() and splitSections() leave it out). The address carries no credential.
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

        $weeks = $this->waiting($person->employeeId);
        $newest = $weeks === [] ? null : CarbonImmutable::parse(max($weeks));

        // Nothing waits: Marcar itself, counting nothing, as before the week to confirm (the app reads it so; the web never lists
        // it, since it leads to the bar's Inicio).
        if ($newest === null) {
            return new WorkerSectionLink('attendance', 'Marcar', 'Su entrada y su salida', route('attendance.device.punch.show', $company->slug));
        }

        return new WorkerSectionLink(
            'attendance',
            'Confirme su semana',
            'Del '.self::day($newest).' al '.self::day($newest->addDays(6)),
            route('attendance.device.week.show', [$company->slug, $newest->toDateString()]),
            count($weeks),
        );
    }

    /**
     * The Mondays of the weeks that wait, each once. Three queries at most: the answers, the person's center and the marks of
     * the last week over.
     *
     * @return list<string>
     */
    private function waiting(string $employeeId): array
    {
        $center = $this->roster->find($employeeId)?->workCenterId;
        $timezone = $center === null ? $this->timezones->forTenant() : $this->timezones->forCenter($center);
        $last = WeekPeriod::containing(CarbonImmutable::now()->subWeek(), $timezone);
        $lastStart = $last->start()->toDateString();

        $answers = WeeklyConfirmation::query()->where('employee_id', $employeeId)
            ->where(fn ($query) => $query->where('status', WeekStatus::Pending)->orWhere('week_start', $lastStart))
            ->get(['week_start', 'status']);
        $weeks = $answers->where('status', WeekStatus::Pending)->map(fn (WeeklyConfirmation $week): string => $week->week_start->toDateString())->values()->all();

        $answered = $answers->contains(fn (WeeklyConfirmation $week): bool => $week->status !== WeekStatus::Pending);
        $marked = ! $answered && AttendanceMark::query()->where('employee_id', $employeeId)
            ->where('marked_at', '>=', $last->startUtc())->where('marked_at', '<', $last->nextStartUtc())->exists();

        return array_values(array_unique($marked ? [...$weeks, $lastStart] : $weeks));
    }

    private static function day(CarbonImmutable $date): string
    {
        return $date->settings(['locale' => 'es'])->translatedFormat('j \d\e F');
    }
}
