<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\MatchesManyIds;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\AttendanceMarkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One mark of a person's working day, stamped by the server (criterio 3.3). Append-only (criterio 5.4): a Postgres trigger
 * rejects UPDATE, DELETE and TRUNCATE. A correction is a new mark that points to the one it replaces, with who and why; a
 * correction without a time voids its original.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $work_center_id
 * @property MarkType $type
 * @property CarbonImmutable|null $marked_at
 * @property MarkMethod $method
 * @property string|null $zone_id
 * @property string|null $latitude
 * @property string|null $longitude
 * @property float|null $accuracy_m
 * @property float|null $distance_m
 * @property string|null $credential_id
 * @property string $timezone The IANA zone of the place it was taken: its local day and time never move.
 * @property string|null $away_center_id Another center of the company where it was taken («fuera de su centro»).
 * @property string|null $visit_center_id A center enabled for the person where it was taken («De visita», criterio 4.2): read at the base center's zone.
 * @property string|null $badge_id The badge and PIN that signed a mark at the center's tablet (criterio 5.5); never with a key.
 * @property string|null $kiosk_id The screen of the center's tablet the mark was made at (criterio 3.4): no position is taken there.
 * @property string|null $corrects_mark_id
 * @property int|null $corrected_by
 * @property string|null $reason
 * @property string|null $return_reason What the person wrote on starting again after a day closed with its end (criterio 5.2): read by who administers Attendance only.
 * @property CarbonImmutable $created_at
 */
#[Fillable(['tenant_id', 'employee_id', 'work_center_id', 'type', 'marked_at', 'method', 'zone_id', 'latitude', 'longitude', 'accuracy_m', 'distance_m', 'credential_id', 'timezone', 'away_center_id', 'visit_center_id', 'badge_id', 'kiosk_id', 'corrects_mark_id', 'corrected_by', 'reason', 'return_reason'])]
#[UseFactory(AttendanceMarkFactory::class)]
final class AttendanceMark extends Model
{
    /** @use HasFactory<AttendanceMarkFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, MatchesManyIds;

    public const null UPDATED_AT = null;

    /** To the microsecond: two marks of the same second still keep their order. */
    protected $dateFormat = 'Y-m-d H:i:s.uP';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MarkType::class,
            'method' => MarkMethod::class,
            'marked_at' => 'immutable_datetime',
            'accuracy_m' => 'float',
            'distance_m' => 'float',
            'corrected_by' => 'integer',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
        ];
    }
}
