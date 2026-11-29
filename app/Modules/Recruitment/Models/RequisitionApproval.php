<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\RequisitionApprovalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One step of the chain that approves a requisition: who, in which order, and what they decided.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $requisition_id
 * @property int $approver_user_id
 * @property int $step
 * @property string|null $decision
 * @property string|null $note
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'requisition_id', 'approver_user_id', 'step', 'decision', 'note', 'decided_at'])]
#[UseFactory(RequisitionApprovalFactory::class)]
final class RequisitionApproval extends Model
{
    /** @use HasFactory<RequisitionApprovalFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'approver_user_id' => 'integer',
            'step' => 'integer',
            'decided_at' => 'immutable_datetime',
        ];
    }
}
