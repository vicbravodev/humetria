<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\OutOfZoneRule;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\AttendanceCenterModeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * How the people of one work center mark (criterio 4.5) and the rules it keeps of its own (criterio 4.1): out of zone, the
 * QR on the start and end, the QR on the breaks, the tolerance of lateness, the authorization of overtime and the internal
 * weekly cap of overtime (0: no cap); null inherits the company's. At most one per center; a center without one goes by the
 * company's policy. Its own rules apply only while the company lets its centers change them (CenterPolicy).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $work_center_id
 * @property CenterMode $mode
 * @property OutOfZoneRule|null $out_of_zone
 * @property bool|null $require_qr_onsite
 * @property bool|null $require_qr_breaks
 * @property int|null $late_tolerance_minutes
 * @property bool|null $overtime_requires_authorization
 * @property int|null $internal_overtime_cap_hours whole hours; 0 is no cap, over a company that has one
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'work_center_id', 'mode', 'out_of_zone', 'require_qr_onsite', 'require_qr_breaks', 'late_tolerance_minutes', 'overtime_requires_authorization', 'internal_overtime_cap_hours'])]
#[UseFactory(AttendanceCenterModeFactory::class)]
final class AttendanceCenterMode extends Model
{
    /** @use HasFactory<AttendanceCenterModeFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /** Whether the people of `$workCenterId` mark in the field. */
    public static function isField(string $workCenterId): bool
    {
        return self::query()->where('work_center_id', $workCenterId)->where('mode', CenterMode::Field)->exists();
    }

    /**
     * The ids of the company's centers that mark in the field.
     *
     * @return array<string, true> by center id
     */
    public static function fieldCenters(): array
    {
        $field = [];
        foreach (self::query()->where('mode', CenterMode::Field)->get(['work_center_id']) as $mode) {
            $field[$mode->work_center_id] = true;
        }

        return $field;
    }

    /**
     * The ids of the company's centers that keep a rule of their own, applied or not (criterio 4.1): any of the six on the
     * company's mode; in the field, only the tolerance, the authorization or the cap, the rules that apply there.
     *
     * @return array<string, true> by center id
     */
    public static function withOwnRules(): array
    {
        $own = [];
        $rows = self::query()
            ->where(fn (Builder $query) => $query->whereNotNull('late_tolerance_minutes')->orWhereNotNull('overtime_requires_authorization')->orWhereNotNull('internal_overtime_cap_hours')
                ->orWhere(fn (Builder $company) => $company->where('mode', CenterMode::Company)
                    ->where(fn (Builder $place) => $place->whereNotNull('out_of_zone')->orWhereNotNull('require_qr_onsite')->orWhereNotNull('require_qr_breaks'))))
            ->get(['work_center_id']);

        foreach ($rows as $mode) {
            $own[$mode->work_center_id] = true;
        }

        return $own;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['mode' => CenterMode::class, 'out_of_zone' => OutOfZoneRule::class, 'require_qr_onsite' => 'boolean', 'require_qr_breaks' => 'boolean', 'late_tolerance_minutes' => 'integer', 'overtime_requires_authorization' => 'boolean', 'internal_overtime_cap_hours' => 'integer'];
    }
}
