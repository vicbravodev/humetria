<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Expenses\Enums\ApprovalDecision;
use Carbon\CarbonImmutable;
use Database\Factories\Expenses\ExpenseApprovalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A step of the chain of a request (diseño §5.4): who had it at which level, and what became of it: approved, rejected
 * with its reason, or moved on without them (skipped: away or inactive; escalated: the days ran out). One approval per
 * level. Accounting, or the owner in its place, decides with no level nor manager: only the user. The reason never reaches
 * the logs.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $request_id
 * @property int|null $level
 * @property string|null $approver_employee_id
 * @property string|null $decided_by_employee_id
 * @property int|null $decided_by_user_id
 * @property ApprovalDecision $decision
 * @property string|null $reason
 * @property CarbonImmutable $decided_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'request_id', 'level', 'approver_employee_id', 'decided_by_employee_id', 'decided_by_user_id', 'decision', 'reason', 'decided_at'])]
#[UseFactory(ExpenseApprovalFactory::class)]
final class ExpenseApproval extends Model
{
    /** @use HasFactory<ExpenseApprovalFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'decided_by_user_id' => 'integer',
            'decision' => ApprovalDecision::class,
            'decided_at' => 'immutable_datetime',
        ];
    }
}
