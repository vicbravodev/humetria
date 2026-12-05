<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Attendance\Enums\OutOfZoneRule;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\AttendancePolicyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * How a company's people may mark (criterios 4.1 to 4.4) and how long their records are kept (criterio 7.1, at least 12
 * months). One per company; the database defaults are the ones the user chose.
 *
 * @property string $id
 * @property string $tenant_id
 * @property OutOfZoneRule $out_of_zone
 * @property int $max_accuracy_m
 * @property bool $require_qr_onsite whether the QR is obligatory on the start and the end (criterios 4.2.1)
 * @property bool $require_qr_breaks whether the QR is obligatory on the break marks too (criterios 4.2.1)
 * @property bool $trusted_may_use_browser
 * @property int $retention_months
 * @property int $late_tolerance_minutes minutes after the start time of a schedule that still count as on time (informational)
 * @property bool $centers_may_override whether its centers may keep their own rules out of zone and of the QR (criterio 4.1); the owner's
 * @property bool $overtime_requires_authorization whether every day with overtime waits for a decision (criterio 2.10)
 * @property int|null $internal_overtime_cap_hours the company's own weekly overtime cap, that only warns; null is none (criterio 2.3)
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'out_of_zone', 'max_accuracy_m', 'require_qr_onsite', 'require_qr_breaks', 'trusted_may_use_browser', 'retention_months', 'late_tolerance_minutes', 'centers_may_override', 'overtime_requires_authorization', 'internal_overtime_cap_hours'])]
#[UseFactory(AttendancePolicyFactory::class)]
final class AttendancePolicy extends Model
{
    /** @use HasFactory<AttendancePolicyFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['out_of_zone' => OutOfZoneRule::class, 'max_accuracy_m' => 'integer', 'require_qr_onsite' => 'boolean', 'require_qr_breaks' => 'boolean', 'trusted_may_use_browser' => 'boolean', 'retention_months' => 'integer', 'late_tolerance_minutes' => 'integer', 'centers_may_override' => 'boolean', 'overtime_requires_authorization' => 'boolean', 'internal_overtime_cap_hours' => 'integer'];
    }
}
