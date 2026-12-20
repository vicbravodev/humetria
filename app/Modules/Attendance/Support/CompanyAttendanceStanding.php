<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Contracts\AttendanceStanding;
use App\Modules\Attendance\Data\AttendanceSetup;
use App\Modules\Attendance\Data\WeekSummary;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\WorkerAccess\Contracts\WorkerBadges;
use Carbon\CarbonImmutable;

/**
 * The counts of «Puesta en marcha» (who has no schedule in effect today, the centers with no zone), of the queue of
 * corrections, of the disputed weeks, of the marks made without a connection that need review, of «Hoy» (TodayAtWork), of
 * this week's overtime against the year's cap and, of the week that last ended in the company's zone, of the weeks still
 * waiting for their person and of the people who broke a limit of arts. 66 or 68, and the centers that mark by rules of
 * their own, the people with a badge for the center's tablet and this week's marks there, and who went past the internal cap
 * of overtime of their base center this week, the days with overtime that wait for RH, and this week's returns to work after a
 * day closed with its end (criterio 5.2). A fixed number of queries whatever the
 * size of the company; the weeks' hours are read as RH's overview reads them (TeamWeek).
 */
final readonly class CompanyAttendanceStanding implements AttendanceStanding
{
    public function __construct(private WorkCenters $workCenters, private Roster $roster, private Timezones $timezones, private TodayAtWork $today, private ScheduleDrift $drift, private WorkerBadges $badges, private IdentityDocuments $identity) {}

    public function current(): AttendanceSetup
    {
        $panel = PanelScope::of($this->workCenters, $this->roster, null);
        $people = $panel->people;
        $today = $this->today->of($panel->byCenter);
        $timezone = $this->timezones->forTenant();
        // This week, in the company's zone, as the overview reads it.
        $thisWeek = WeekPeriod::containing(CarbonImmutable::now(), $timezone);
        $weeks = TeamWeek::summaries($people, $thisWeek);
        $cap = TeamWeek::capCounts($weeks, LegalLimits::yearOfWeek($thisWeek->start()));
        $lastWeek = WeekPeriod::ofDate($thisWeek->start()->subWeek(), $timezone);
        // Whoever was of that week, a person who left and marked in it too: what they worked is paid all the same.
        $ofLastWeek = PanelScope::of($this->workCenters, $this->roster, null, $lastWeek)->people;
        $zoned = AttendanceZone::query()->distinct()->get(['work_center_id'])->map(fn (AttendanceZone $zone): string => $zone->work_center_id)->all();
        $policy = CompanyPolicy::current();
        $modes = AttendanceCenterMode::query()->get()->keyBy('work_center_id')->all();
        $field = array_keys(array_filter($modes, fn (AttendanceCenterMode $mode): bool => $mode->mode === CenterMode::Field));
        $bases = self::bases($panel->byCenter);
        // The day the CURP is due by the company's size (Transitorio Segundo), none up to ten people.
        $curpDue = ImplementationCalendar::dueFor(count($people));

        return new AttendanceSetup(
            $policy->exists,
            count($people) - ($people === [] ? 0 : AttendanceSchedule::query()->among('employee_id', $people)->startedBy(CarbonImmutable::now($timezone)->toDateString())->distinct()->count('employee_id')),
            CorrectionDays::inTab(CorrectionStatus::Pending)->count(),
            WeeklyConfirmation::query()->where('status', WeekStatus::Disputed)->count(),
            OfflineMarkPages::needsReviewCount(),
            // A center in the field needs no zone.
            centersWithoutZones: count(array_diff(array_keys($panel->names), $zoned, $field)),
            // Only who can still answer: a person who left keeps the week, but nobody waits for them.
            unconfirmedWeeks: $people === [] ? 0 : WeeklyConfirmation::query()->among('employee_id', $people)->where('week_start', $lastWeek->start()->toDateString())->where('status', WeekStatus::Pending)->count(),
            overLimits: count(array_filter(TeamWeek::summaries($ofLastWeek, $lastWeek), fn (WeekSummary $summary): bool => $summary->flags !== [])),
            notArrivedToday: $today['notArrived'],
            lateToday: $today['late'],
            openYesterday: $today['openYesterday'],
            nearOvertimeCap: $cap['near'],
            overOvertimeCap: $cap['over'],
            driftedSchedules: count($this->drift->of($people)),
            centersWithOwnRules: count(array_filter(array_keys($panel->names), fn (string $id): bool => CenterPolicy::ownCount($policy, $modes[$id] ?? null) > 0)),
            peopleInMoreCenters: count(array_filter(PersonCenters::forMany($bases))),
            peopleWithBadge: $this->badges->count(),
            tabletMarksThisWeek: AttendanceMark::query()->where('method', MarkMethod::KioskBadge)->where('marked_at', '>=', $thisWeek->startUtc())->count(),
            overInternalCap: self::overInternalCap($weeks, $bases, $policy, $modes),
            overtimeToAuthorize: OvertimeRules::waiting()->count(),
            returnsThisWeek: $people === [] ? 0 : count(EffectiveMarks::withReturns($people, $thisWeek->start(), $thisWeek->end(), ScheduleTimeline::of($people))[1]),
            // The record for the authority names each person by their CURP (Disposiciones de la STPS, Cuarta III).
            withoutCurp: count($this->identity->withoutCurp($people)),
            curpDue: $curpDue,
            curpDaysLeft: $curpDue === null ? null : max(0, (int) CarbonImmutable::now($timezone)->startOfDay()->diffInDays(CarbonImmutable::parse($curpDue, $timezone))),
        );
    }

    /**
     * How many of this week's people went past the internal cap of their base center (criterio 2.3), from the policy and the
     * centers' rows already read: no query.
     *
     * @param  array<string, WeekSummary>  $weeks  by employee id
     * @param  array<string, string>  $bases  the base center of each, by employee id
     * @param  array<array-key, AttendanceCenterMode>  $modes  the centers' rows, by center id
     */
    private static function overInternalCap(array $weeks, array $bases, AttendancePolicy $policy, array $modes): int
    {
        $over = array_filter($weeks, fn (WeekSummary $week, string $id): bool => TeamWeek::overInternalCap($week, CenterPolicy::merge($policy, $modes[$bases[$id] ?? ''] ?? null)->internal_overtime_cap_hours) !== null, ARRAY_FILTER_USE_BOTH);

        return count($over);
    }

    /**
     * The center of each active person, by employee id.
     *
     * @param  array<string, list<string>>  $byCenter
     * @return array<string, string>
     */
    private static function bases(array $byCenter): array
    {
        $bases = [];

        foreach ($byCenter as $centerId => $people) {
            foreach ($people as $person) {
                $bases[$person] = $centerId;
            }
        }

        return $bases;
    }
}
