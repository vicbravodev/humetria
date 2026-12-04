<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\AttendancePersonCenterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A center a person may also mark in besides their base one (criterio 4.2): there its QR, its zones and its rules count, and
 * the mark is «De visita». Up to 3 per person, in the order RH chose them (`slot`). Read through PersonCenters, which leaves
 * out the base and every archived center.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $work_center_id
 * @property int $slot
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'employee_id', 'work_center_id', 'slot'])]
#[UseFactory(AttendancePersonCenterFactory::class)]
final class AttendancePersonCenter extends Model
{
    /** @use HasFactory<AttendancePersonCenterFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['slot' => 'integer'];
    }
}
