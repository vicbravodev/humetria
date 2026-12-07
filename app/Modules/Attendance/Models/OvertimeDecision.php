<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\MatchesManyIds;
use App\Modules\Attendance\Enums\OvertimeVerdict;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\OvertimeDecisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What RH decided of a person's day with overtime (criterio 2.10), with the minutes it decided and its reason. Insert-only:
 * changing a decision is a new row, ordered by `seq`, never by `created_at` nor the id.
 *
 * @property string $id
 * @property int $seq
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $date Y-m-d, the local date of the day
 * @property int $minutes
 * @property OvertimeVerdict $decision
 * @property string $reason
 * @property int $decided_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['tenant_id', 'employee_id', 'date', 'minutes', 'decision', 'reason', 'decided_by'])]
#[Table('attendance_overtime_decisions')]
#[UseFactory(OvertimeDecisionFactory::class)]
final class OvertimeDecision extends Model
{
    /** @use HasFactory<OvertimeDecisionFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, MatchesManyIds;

    public const null UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['decision' => OvertimeVerdict::class, 'minutes' => 'integer', 'decided_by' => 'integer', 'seq' => 'integer'];
    }
}
