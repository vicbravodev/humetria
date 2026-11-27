<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\MatchesManyIds;
use App\Modules\Expenses\Enums\OverdueResolution;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use Carbon\CarbonImmutable;
use Database\Factories\Expenses\ExpenseRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What a person asks for (diseño §5.1): an advance or a reimbursement, with its reason, its dates and the sum of its lines.
 * `required_levels` is frozen when it is asked; `current_level` is the step in progress, from 1, the level its next
 * approval is taken at; `approver_employee_id` is who has that step (none once it left the managers). The reason never
 * reaches the logs.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property RequestKind $kind
 * @property RequestStatus $status
 * @property string $reason
 * @property string|null $project_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property int $amount_cents
 * @property int $required_levels
 * @property int $current_level
 * @property string|null $approver_employee_id
 * @property CarbonImmutable $step_started_on
 * @property CarbonImmutable|null $owner_alerted_at
 * @property int|null $released_cents
 * @property CarbonImmutable|null $released_at
 * @property CarbonImmutable|null $proof_due_on
 * @property int|null $returned_cents
 * @property string|null $parent_request_id
 * @property CarbonImmutable|null $proof_reminded_at
 * @property CarbonImmutable|null $overdue_at
 * @property OverdueResolution|null $overdue_resolution
 * @property CarbonImmutable|null $settled_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'employee_id', 'kind', 'status', 'reason', 'project_id', 'starts_on', 'ends_on', 'amount_cents', 'required_levels', 'current_level', 'approver_employee_id', 'step_started_on', 'owner_alerted_at', 'released_cents', 'released_at', 'proof_due_on', 'proof_reminded_at', 'returned_cents', 'parent_request_id', 'overdue_at', 'overdue_resolution', 'settled_at', 'cancelled_at'])]
#[UseFactory(ExpenseRequestFactory::class)]
final class ExpenseRequest extends Model
{
    /** @use HasFactory<ExpenseRequestFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, MatchesManyIds;

    /**
     * Where it goes once nobody of its managers is left to take it: an advance to have its money released, a reimbursement
     * to the review of its receipts, and the reimbursement of what an advance did not cover approved, its receipts already
     * accepted by accounting.
     */
    public function afterManagers(): RequestStatus
    {
        return $this->parent_request_id === null ? RequestStatus::withAccounting($this->kind) : RequestStatus::Approved;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => RequestKind::class,
            'status' => RequestStatus::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'amount_cents' => 'integer',
            'required_levels' => 'integer',
            'current_level' => 'integer',
            'step_started_on' => 'immutable_date',
            'owner_alerted_at' => 'immutable_datetime',
            'released_cents' => 'integer',
            'released_at' => 'immutable_datetime',
            'proof_due_on' => 'immutable_date',
            'returned_cents' => 'integer',
            'proof_reminded_at' => 'immutable_datetime',
            'overdue_at' => 'immutable_datetime',
            'overdue_resolution' => OverdueResolution::class,
            'settled_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** How the person and the panel read where it stands: an advance whose proof is late and unresolved is «Vencido», as its tab counts it. */
    public function statusLabel(): string
    {
        return $this->status === RequestStatus::Released && $this->overdue_at !== null && $this->overdue_resolution === null
            ? 'Vencido'
            : $this->status->labelFor($this->kind);
    }
}
