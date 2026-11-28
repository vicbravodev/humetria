<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\SearchesText;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\RequisitionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An opening a manager asks for. Once approved it becomes a vacancy, whose level, openings and salary range it fixes.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $requested_by_employee_id
 * @property string $job_title
 * @property string|null $job_category
 * @property string|null $job_level
 * @property string $work_center_id
 * @property string|null $area
 * @property int $openings_count
 * @property string $reason
 * @property string|null $replaces_employee_id
 * @property int|null $salary_min_cents
 * @property int|null $salary_max_cents
 * @property string|null $salary_unit
 * @property string $justification
 * @property RequisitionStatus $status
 * @property string|null $change_note
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'requested_by_employee_id', 'job_title', 'job_category', 'job_level', 'work_center_id', 'area', 'openings_count', 'reason', 'replaces_employee_id', 'salary_min_cents', 'salary_max_cents', 'salary_unit', 'justification', 'status', 'change_note', 'decided_at', 'reminded_at'])]
#[UseFactory(RequisitionFactory::class)]
final class Requisition extends Model
{
    /** @use HasFactory<RequisitionFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, SearchesText;

    /** After this many days without an answer, whoever approves requisitions is reminded of one, once. */
    public const int REMIND_AFTER_DAYS = 5;

    /** Whether the manager gave the whole range: from, to and its unit. */
    public function hasRange(): bool
    {
        return $this->salary_min_cents !== null && $this->salary_max_cents !== null && $this->salary_unit !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'openings_count' => 'integer',
            'salary_min_cents' => 'integer',
            'salary_max_cents' => 'integer',
            'status' => RequisitionStatus::class,
            'decided_at' => 'immutable_datetime',
            'reminded_at' => 'immutable_datetime',
        ];
    }
}
