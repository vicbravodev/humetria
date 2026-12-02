<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Contracts\AttendanceStanding;
use App\Modules\Attendance\Data\AttendanceSetup;
use App\Modules\Attendance\Data\WeekSummary;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Carbon\CarbonImmutable;

/**
 * The counts of «Puesta en marcha» (who has no schedule in effect today, the centers with no zone), of the queue of
 * corrections, of the disputed weeks, of the marks made without a connection that need review, of «Hoy» (TodayAtWork), of
 * this week's overtime against the year's cap and, of the week that last ended in the company's zone, of the weeks still
 * waiting for their person and of the people who broke a limit of arts. 66 or 68. A fixed number of queries whatever the
 * size of the company; the weeks' hours are read as RH's overview reads them (TeamWeek).
 */
final readonly class CompanyAttendanceStanding implements AttendanceStanding
{
    public function __construct(private WorkCenters $workCenters, private Roster $roster, private Timezones $timezones, private TodayAtWork $today, private ScheduleDrift $drift) {}

    public function current(): AttendanceSetup
    {
        $panel = PanelScope::of($this->workCenters, $this->roster, null);
        $people = $panel->people;
        $today = $this->today->of($panel->byCenter);
        $timezone = $this->timezones->forTenant();
        // This week, in the company's zone, as the overview reads it.
        $thisWeek = WeekPeriod::containing(CarbonImmutable::now(), $timezone);
        $cap = TeamWeek::capCounts(TeamWeek::summaries($people, $thisWeek), LegalLimits::yearOfWeek($thisWeek->start()));
        $lastWeek = WeekPeriod::ofDate($thisWeek->start()->subWeek(), $timezone);
        // Whoever was of that week, a person who left and marked in it too: what they worked is paid all the same.
        $ofLastWeek = PanelScope::of($this->workCenters, $this->roster, null, $lastWeek)->people;
        $zoned = AttendanceZone::query()->distinct()->get(['work_center_id'])->map(fn (AttendanceZone $zone): string => $zone->work_center_id)->all();

        return new AttendanceSetup(
            AttendancePolicy::query()->exists(),
            count($people) - ($people === [] ? 0 : AttendanceSchedule::query()->among('employee_id', $people)->startedBy(CarbonImmutable::now($timezone)->toDateString())->distinct()->count('employee_id')),
            CorrectionRequest::query()->where('status', CorrectionStatus::Pending)->count(),
            WeeklyConfirmation::query()->where('status', WeekStatus::Disputed)->count(),
            OfflineMarkPages::needsReviewCount(),
            // A center in the field needs no zone.
            centersWithoutZones: count(array_diff(array_keys($panel->names), $zoned, array_keys(AttendanceCenterMode::fieldCenters()))),
            // Only who can still answer: a person who left keeps the week, but nobody waits for them.
            unconfirmedWeeks: $people === [] ? 0 : WeeklyConfirmation::query()->among('employee_id', $people)->where('week_start', $lastWeek->start()->toDateString())->where('status', WeekStatus::Pending)->count(),
            overLimits: count(array_filter(TeamWeek::summaries($ofLastWeek, $lastWeek), fn (WeekSummary $summary): bool => $summary->flags !== [])),
            notArrivedToday: $today['notArrived'],
            lateToday: $today['late'],
            openYesterday: $today['openYesterday'],
            nearOvertimeCap: $cap['near'],
            overOvertimeCap: $cap['over'],
            driftedSchedules: count($this->drift->of($people)),
        );
    }
}
