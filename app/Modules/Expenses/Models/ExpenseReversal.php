<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\ReversalKind;
use Carbon\CarbonImmutable;
use Database\Factories\Expenses\ExpenseReversalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A decision of accounting undone (C-29): which (a receipt and what it was, a payment, a return, a release or a rejection),
 * when it had been decided, who undid it, when and why. Only accounting reads it, in the history of the panel; the person
 * never sees it nor learns of it. The reason never reaches the logs nor the audit trail.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $request_id
 * @property ReversalKind $kind
 * @property string|null $line_id
 * @property LineStatus|null $line_status
 * @property string|null $approval_id
 * @property string $reason
 * @property int $undone_by_user_id
 * @property CarbonImmutable $decided_at
 * @property CarbonImmutable $undone_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'request_id', 'kind', 'line_id', 'line_status', 'approval_id', 'reason', 'undone_by_user_id', 'decided_at', 'undone_at'])]
#[UseFactory(ExpenseReversalFactory::class)]
final class ExpenseReversal extends Model
{
    /** @use HasFactory<ExpenseReversalFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ReversalKind::class,
            'line_status' => LineStatus::class,
            'undone_by_user_id' => 'integer',
            'decided_at' => 'immutable_datetime',
            'undone_at' => 'immutable_datetime',
        ];
    }
}
