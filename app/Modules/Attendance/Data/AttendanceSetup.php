<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Data;

/**
 * `policyReviewed` says RH saved the company's policy («Puesta en marcha»); `unscheduled` counts the active people of the
 * centers in use without a schedule; `pendingCorrections` the requests to correct a mark that wait for RH; `disputedWeeks`
 * the weeks people disputed that wait for RH to resolve them, of any week; `offlineNeedsReview` the marks made without a
 * connection that nobody reviewed and have flags or arrived over a week ago (a count, never whose); `centersWithoutZones`
 * the centers in use, not in the field, with no zone to mark in; and, of the week that last ended, `unconfirmedWeeks` the
 * active people whose week still waits for their answer and `overLimits` the people whose week broke a limit of arts. 66
 * or 68 (criterios 2.3, 2.4 and 5.2).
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
    ) {}
}
