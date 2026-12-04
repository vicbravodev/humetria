<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Carbon\CarbonImmutable;

/**
 * What RH reads of how each mark was taken (criterios 3.4 and 5.3): whether it read the center's code (`read`, `without`,
 * or `not_asked` where its mode never asks it), where it was against the zones (`in_zone`, `out_of_zone`, `no_zones`
 * when there was a position and nothing to compare it with, `unlocated`, `not_asked` where no position is taken, `erased` once
 * forgotten at the end of the retention, `field`, `remote`, `away` at another center) and
 * the key that signed it (`passkey`, `device_key` for the plan B without a connection, `badge` at the center's tablet, where
 * the place is the screen: `kiosk`). A mark RH made says none of the
 * three. Never the coordinates: whoever manages the registro also reads the zone's name, the meters to it and the
 * accuracy, and whether there is a point to see on the map (its own route, to the audit trail). A mark taken on a visit
 * names the center enabled for the person where it was taken (`visit`, criterio 6.1), to whoever reads; the rest say nothing.
 */
final class MarkEvidence
{
    /** No company keeps the registro less than this (PolicyRequest): a mark received since keeps its position. */
    private const int SHORTEST_RETENTION_MONTHS = 12; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * @param  list<AttendanceMark>  $marks
     * @return array<string, array<string, mixed>> by mark id
     */
    public static function of(array $marks, bool $place): array
    {
        $ids = array_map(fn (AttendanceMark $mark): string => $mark->id, array_values(array_filter($marks, self::offline(...))));
        $origins = OfflineOrigins::of($ids);
        $zoneIds = array_values(array_unique(array_filter(array_map(fn (AttendanceMark $mark): ?string => $mark->zone_id, $marks))));
        $zones = $place && $zoneIds !== [] ? AttendanceZone::query()->whereIn('id', $zoneIds)->pluck('name', 'id')->all() : [];
        $forgottenBy = self::forgottenBy($marks);
        // The centers' names only when a mark was taken on a visit: a week without one costs no query.
        $names = array_any($marks, fn (AttendanceMark $mark): bool => $mark->visit_center_id !== null)
            ? array_column(array_map(fn (WorkCenterSummary $center): array => [$center->id, $center->name], resolve(WorkCenters::class)->all()), 1, 0)
            : [];
        $evidence = [];

        foreach ($marks as $mark) {
            $corrected = $mark->method === MarkMethod::Correction;
            $visit = $names[$mark->visit_center_id ?? ''] ?? null;
            $evidence[$mark->id] = [
                ...$visit === null ? [] : ['visit' => $visit],
                'qr' => $corrected ? null : self::qr($mark->method),
                'location' => $corrected ? null : self::location($mark, $forgottenBy, self::offline($mark) && ! ($origins[$mark->id]['positionMissing'] ?? true)),
                'key' => match (true) {
                    $corrected => null,
                    isset($origins[$mark->id]) => $origins[$mark->id]['signer'],
                    $mark->badge_id !== null => 'badge',
                    default => $mark->credential_id === null ? null : 'passkey',
                },
                ...$place ? [
                    'zone' => $zones[$mark->zone_id ?? ''] ?? null,
                    'meters' => $mark->distance_m === null ? null : (int) round($mark->distance_m),
                    'accuracy' => $mark->accuracy_m === null ? null : (int) round($mark->accuracy_m),
                    'located' => $mark->latitude !== null,
                ] : [],
            ];
        }

        return $evidence;
    }

    private static function offline(AttendanceMark $mark): bool
    {
        return in_array($mark->method, [MarkMethod::OfflineQr, MarkMethod::OfflineDeclared], true);
    }

    /** Whether the mark read the center's code: `read`, `without` or `not_asked`. */
    public static function qr(MarkMethod $method): string
    {
        return match ($method) {
            MarkMethod::QrAndGeofence, MarkMethod::Qr, MarkMethod::OfflineQr => 'read',
            MarkMethod::OfflineDeclared => 'without',
            default => 'not_asked',
        };
    }

    /**
     * Where the mark fell against the zones, never the point: see the class. With no position at all, `not_asked` where none
     * is taken (trusted staff by the browser, criterio 4.4; a mark made without a connection whose delivery did not miss one,
     * `$unread`, 3.3.1) and `erased` when it was forgotten at the end of the company's retention (7.2, `$forgottenBy`):
     * neither is a missing position nor one out of a zone.
     */
    public static function location(AttendanceMark $mark, ?CarbonImmutable $forgottenBy = null, bool $unread = false): string
    {
        return match (true) {
            $mark->method === MarkMethod::Remote => 'remote',
            in_array($mark->method, [MarkMethod::Field, MarkMethod::FieldUnlocated], true) => 'field',
            $mark->away_center_id !== null => 'away',
            // At the center's tablet the screen is the place: no position is taken (criterio 3.4).
            $mark->method === MarkMethod::KioskBadge => 'kiosk',
            $mark->zone_id !== null => 'in_zone',
            $mark->distance_m !== null => 'out_of_zone',
            $mark->latitude !== null => 'no_zones',
            $mark->method === MarkMethod::TrustedBrowser, $unread => 'not_asked',
            $forgottenBy !== null && $mark->created_at->lessThanOrEqualTo($forgottenBy) => 'erased',
            default => 'unlocated',
        };
    }

    /**
     * Before when a mark received has had its position forgotten (ForgetMarkPositions): only read when one of these marks has
     * none and was received at least the shortest retention ago, so a recent week costs no query.
     *
     * @param  iterable<AttendanceMark>  $marks
     */
    public static function forgottenBy(iterable $marks): ?CarbonImmutable
    {
        $shortest = now()->subMonthsNoOverflow(self::SHORTEST_RETENTION_MONTHS);

        foreach ($marks as $mark) {
            if ($mark->latitude === null && $mark->created_at->lessThanOrEqualTo($shortest)) {
                return now()->subMonthsNoOverflow(CompanyPolicy::current()->retention_months)->toImmutable();
            }
        }

        return null;
    }
}
