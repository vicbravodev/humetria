<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceZone;
use Illuminate\Support\Facades\Log;

/**
 * Who looked at where a person marked (criterio 3.4: a personal datum only authorized roles see): the point of one mark, its
 * accuracy and the zone it fell in, for the map of RH's page of the person. Each look goes to the log and the audit trail
 * as `attendance.location_viewed` with the ids of the mark and the person, never the point. A mark of another company,
 * or one with no point, is not found.
 */
final readonly class ViewMarkLocation
{
    public function __construct(private RecordAudit $audit) {}

    /**
     * @return array{latitude: float, longitude: float, accuracy: int|null, zone: array{name: string, latitude: float, longitude: float, radius: int}|null}
     */
    public function handle(string $markId): array
    {
        $mark = AttendanceMark::query()->whereKey($markId)->whereNotNull('latitude')->whereNotNull('longitude')->firstOrFail();
        $zone = $mark->zone_id === null ? null : AttendanceZone::query()->find($mark->zone_id);
        $ids = ['mark_id' => $mark->id, 'employee_id' => $mark->employee_id];

        Log::info('attendance.location_viewed', $ids);
        $this->audit->handle('attendance.location_viewed', metadata: $ids);

        return [
            'latitude' => (float) $mark->latitude,
            'longitude' => (float) $mark->longitude,
            'accuracy' => $mark->accuracy_m === null ? null : (int) round($mark->accuracy_m),
            'zone' => $zone === null ? null : [
                'name' => $zone->name,
                'latitude' => (float) $zone->latitude,
                'longitude' => (float) $zone->longitude,
                'radius' => $zone->radius_m,
            ],
        ];
    }
}
