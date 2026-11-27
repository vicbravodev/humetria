<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Expenses\ExpenseApproverOverrideFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Who approves the expenses of one person when the org chart does not say it (diseño §5.4): it replaces only the first
 * level; the rest follows the person's chain. Never the person themself.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $approver_employee_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'employee_id', 'approver_employee_id'])]
#[UseFactory(ExpenseApproverOverrideFactory::class)]
final class ExpenseApproverOverride extends Model
{
    /** @use HasFactory<ExpenseApproverOverrideFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;
}
