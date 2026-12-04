<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendancePolicy;

/**
 * The policy a work center marks by (criterio 4.1): the company's, with the center's own rule out of zone, QR on the start
 * and end and QR on the breaks over it, each one the center set (null inherits). Only while the company lets its centers
 * change them; with the permission off, what a center kept is not applied. A center in the field has none (criterio 4.5).
 * Everything else (accuracy, trusted staff, retention, tolerance) is the company's. What it gives is never saved: an unsaved
 * copy, so `exists` says nothing of the company's policy (read CompanyPolicy for that).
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
        $own = self::applied($company, $center);
        $policy = $company->replicate();
        $policy->out_of_zone = $own->out_of_zone ?? $company->out_of_zone;
        $policy->require_qr_onsite = $own->require_qr_onsite ?? $company->require_qr_onsite;
        $policy->require_qr_breaks = $own->require_qr_breaks ?? $company->require_qr_breaks;

        return $policy;
    }

    /** How many of the three rules `$center` applies of its own: none while the company does not let it, or in the field. */
    public static function ownCount(AttendancePolicy $company, ?AttendanceCenterMode $center): int
    {
        $own = self::applied($company, $center);

        return $own === null ? 0 : count(array_filter([$own->out_of_zone, $own->require_qr_onsite, $own->require_qr_breaks], fn (mixed $rule): bool => $rule !== null));
    }

    /** The center's row when its rules apply: the company lets its centers change them and it does not mark in the field. */
    private static function applied(AttendancePolicy $company, ?AttendanceCenterMode $center): ?AttendanceCenterMode
    {
        return $company->centers_may_override && $center?->mode === CenterMode::Company ? $center : null;
    }
}
