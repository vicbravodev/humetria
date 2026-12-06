<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\MatchesManyIds;
use App\Modules\Attendance\Enums\OvertimeStatus;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\OvertimeDayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A day a person worked overtime on, as criterio 2.9 counts it, and where it stands (criterio 2.10): what the queue of
 * days to authorize and its counts read. It follows the marks (SyncOvertimeDays): never the source of the minutes, which
 * are counted live (OvertimeWeeks); a day left with no overtime goes, its decisions stay.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $date Y-m-d, the local date of the day
 * @property int $minutes
 * @property OvertimeStatus $status
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'employee_id', 'date', 'minutes', 'status'])]
#[Table('attendance_overtime_days')]
#[UseFactory(OvertimeDayFactory::class)]
final class OvertimeDay extends Model
{
    /** @use HasFactory<OvertimeDayFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, MatchesManyIds;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => OvertimeStatus::class, 'minutes' => 'integer'];
    }
}
