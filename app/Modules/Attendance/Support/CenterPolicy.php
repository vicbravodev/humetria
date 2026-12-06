<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendancePolicy;

/**
 * The policy a work center marks by (criterio 4.1): the company's, with the center's own rules over it, each one the center
 * set (null inherits): out of zone, QR on the start and end and QR on the breaks, which a center in the field never applies
 * (criterio 4.5); the tolerance of lateness, the authorization of overtime and the internal weekly cap (0: no cap), which it
 * does. Only while the company lets its centers change them; with the permission off, what a center kept is not applied.
 * Everything else (accuracy, trusted staff, retention) is the company's. What it gives is never saved: an unsaved copy, so
 * `exists` says nothing of the company's policy (read CompanyPolicy for that).
 */
final class CenterPolicy
{
    public static function for(string $centerId): AttendancePolicy
    {
        return self::forMany([$centerId])[$centerId];
    }

    /**
     * @param  list<string>  $centerIds
     * @return array<string, AttendancePolicy> by center id, in the order given
     */
    public static function forMany(array $centerIds): array
    {
        $company = CompanyPolicy::current();
        $rows = $company->centers_may_override
            ? AttendanceCenterMode::query()->whereIn('work_center_id', $centerIds)->get()->keyBy('work_center_id')->all()
            : [];
        $policies = [];

        foreach ($centerIds as $id) {
            $policies[$id] = self::merge($company, $rows[$id] ?? null);
        }

        return $policies;
    }

    /** The company's policy with the rules `$center` keeps over it, when they apply: for whoever already read both. */
    public static function merge(AttendancePolicy $company, ?AttendanceCenterMode $center): AttendancePolicy
    {
        $place = self::placeRules($company, $center);
        $time = self::timeRules($company, $center);
        $policy = $company->replicate();
        $policy->out_of_zone = $place->out_of_zone ?? $company->out_of_zone;
        $policy->require_qr_onsite = $place->require_qr_onsite ?? $company->require_qr_onsite;
        $policy->require_qr_breaks = $place->require_qr_breaks ?? $company->require_qr_breaks;
        $policy->late_tolerance_minutes = $time->late_tolerance_minutes ?? $company->late_tolerance_minutes;
        $policy->overtime_requires_authorization = $time->overtime_requires_authorization ?? $company->overtime_requires_authorization;
        $cap = $time?->internal_overtime_cap_hours;
        $policy->internal_overtime_cap_hours = $cap === null ? $company->internal_overtime_cap_hours : ($cap === 0 ? null : $cap);

        return $policy;
    }

    /** How many of the six rules `$center` applies of its own: none while the company does not let it; in the field, only the three of time. */
    public static function ownCount(AttendancePolicy $company, ?AttendanceCenterMode $center): int
    {
        $place = self::placeRules($company, $center);
        $time = self::timeRules($company, $center);
        $own = [
            $place?->out_of_zone, $place?->require_qr_onsite, $place?->require_qr_breaks,
            $time?->late_tolerance_minutes, $time?->overtime_requires_authorization, $time?->internal_overtime_cap_hours,
        ];

        return count(array_filter($own, fn (mixed $rule): bool => $rule !== null));
    }

    /** The center's row when its rules of place (zone and QR) apply: the company lets its centers change them and it does not mark in the field. */
    private static function placeRules(AttendancePolicy $company, ?AttendanceCenterMode $center): ?AttendanceCenterMode
    {
        return $center?->mode === CenterMode::Company ? self::timeRules($company, $center) : null;
    }

    /** The center's row when its rules of time (tolerance, authorization and cap) apply: the company lets its centers change them, in any mode. */
    private static function timeRules(AttendancePolicy $company, ?AttendanceCenterMode $center): ?AttendanceCenterMode
    {
        return $company->centers_may_override ? $center : null;
    }
}
