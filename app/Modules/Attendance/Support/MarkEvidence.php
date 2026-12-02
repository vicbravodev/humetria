<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceZone;

/**
 * What RH reads of how each mark was taken (criterios 3.4 and 5.3): whether it read the center's code (`read`, `without`,
 * or `not_asked` where its mode never asks it), where it was against the zones (`in_zone`, `out_of_zone`, `no_zones`
 * when there was a position and nothing to compare it with, `unlocated`, `field`, `remote`, `away` at another center) and
 * the key that signed it (`passkey`, `device_key` for the plan B without a connection). A mark RH made says none of the
 * three. Never the coordinates: whoever manages the registro also reads the zone's name, the meters to it and the
 * accuracy, and whether there is a point to see on the map (its own route, to the audit trail).
 */
final class MarkEvidence
{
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
        $evidence = [];

        foreach ($marks as $mark) {
            $corrected = $mark->method === MarkMethod::Correction;
            $evidence[$mark->id] = [
                'qr' => $corrected ? null : self::qr($mark->method),
                'location' => $corrected ? null : self::location($mark),
                'key' => match (true) {
                    $corrected => null,
                    isset($origins[$mark->id]) => $origins[$mark->id]['signer'],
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

    /** Where the mark fell against the zones, never the point: see the class. */
    public static function location(AttendanceMark $mark): string
    {
        return match (true) {
            $mark->method === MarkMethod::Remote => 'remote',
            in_array($mark->method, [MarkMethod::Field, MarkMethod::FieldUnlocated], true) => 'field',
            $mark->away_center_id !== null => 'away',
            $mark->zone_id !== null => 'in_zone',
            $mark->distance_m !== null => 'out_of_zone',
            $mark->latitude !== null => 'no_zones',
            default => 'unlocated',
        };
    }
}
