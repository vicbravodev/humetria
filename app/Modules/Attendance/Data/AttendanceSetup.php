<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Data;

/**
 * `policyReviewed` says RH saved the company's policy («Puesta en marcha»); `unscheduled` counts the active people of the
 * centers in use without a schedule; `pendingCorrections` the days (a person and a day) with corrections that wait for RH; `disputedWeeks`
 * the weeks people disputed that wait for RH to resolve them, of any week; `offlineNeedsReview` the marks made without a
 * connection that nobody reviewed and have flags or arrived over a week ago (a count, never whose); `centersWithoutZones`
 * the centers in use, not in the field, with no zone to mark in; and, of the week that last ended, `unconfirmedWeeks` the
 * active people whose week still waits for their answer and `overLimits` the people whose week broke a limit of arts. 66
 * or 68 (criterios 2.3, 2.4 and 5.2). Of today, in each center's zone: `notArrivedToday` whose start time and tolerance
 * passed with no start, `lateToday` who started past them, `openYesterday` yesterday's days left with no end (TodayAtWork).
 * Of this week: `nearOvertimeCap` the people from 80 % of the year's weekly cap of overtime, `overOvertimeCap` those over
 * it (criterio 2.3). Of the last 4 weeks: `driftedSchedules` the people whose average day is more than 30 min away from
 * their schedule («Desfasados», ScheduleDrift). `centersWithOwnRules` the centers in use whose own rules apply, of zone or
 * QR or of tolerance or overtime (criterio 4.1: the company lets them; in the field only those of tolerance and overtime). `peopleInMoreCenters` the active people who may also
 * mark in another center besides their own (criterio 4.2). `peopleWithBadge` the active people with a badge in use for the
 * center's tablet, and `tabletMarksThisWeek` the marks made there this week (criterios 4.2 and 5.5). `overInternalCap` the
 * people whose overtime this week went past the internal cap of their base center (criterio 2.3: it only warns, never
 * whom). `overtimeToAuthorize` the days with overtime that wait for RH's decision, of whoever's base center asks it
 * (criterio 2.10). `returnsThisWeek` the starts of this week that returned to work after a day closed with its end
 * (criterio 5.2): a count, never whose nor why. `withoutCurp` the active people of the centers in use with no CURP recorded,
 * which the record for the authority asks (Disposiciones de la STPS, Cuarta III): a count, never whose; `curpDue` the day the
 * company's size puts on it (Transitorio Segundo), Y-m-d, null up to ten people, and `curpDaysLeft` the days left to it in the
 * company's time zone (0 from that day on). Built with named arguments.
 */
final readonly class AttendanceSetup
{
    public function __construct(
        public bool $policyReviewed,
        public int $unscheduled,
        public int $pendingCorrections,
        public int $disputedWeeks = 0,
        public int $offlineNeedsReview = 0,
        public int $centersWithoutZones = 0,
        public int $unconfirmedWeeks = 0,
        public int $overLimits = 0,
        public int $notArrivedToday = 0,
        public int $lateToday = 0,
        public int $openYesterday = 0,
        public int $nearOvertimeCap = 0,
        public int $overOvertimeCap = 0,
        public int $driftedSchedules = 0,
        public int $centersWithOwnRules = 0,
        public int $peopleInMoreCenters = 0,
        public int $peopleWithBadge = 0,
        public int $tabletMarksThisWeek = 0,
        public int $overInternalCap = 0,
        public int $overtimeToAuthorize = 0,
        public int $returnsThisWeek = 0,
        public int $withoutCurp = 0,
        public ?string $curpDue = null,
        public ?int $curpDaysLeft = null,
    ) {}
}
