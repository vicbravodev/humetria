<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Expenses\Enums\PolicyScope;
use Carbon\CarbonImmutable;
use Database\Factories\Expenses\ExpensePolicyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The caps of expenses of a target (diseño §5.5): the whole company, a staff group or a job grade; one policy per target.
 * Going over a cap never blocks: the line is marked and whoever approves sees it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property PolicyScope $scope
 * @property string|null $staff_group
 * @property string|null $job_grade_id
 * @property int|null $no_invoice_cap_cents
 * @property int|null $no_invoice_request_cap_cents
 * @property bool $accept_up_to_cap
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'name', 'scope', 'staff_group', 'job_grade_id', 'no_invoice_cap_cents', 'no_invoice_request_cap_cents', 'accept_up_to_cap'])]
#[UseFactory(ExpensePolicyFactory::class)]
final class ExpensePolicy extends Model
{
    /** @use HasFactory<ExpensePolicyFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return HasMany<ExpensePolicyCap, $this>
     */
    public function caps(): HasMany
    {
        return $this->hasMany(ExpensePolicyCap::class, 'policy_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['scope' => PolicyScope::class, 'no_invoice_cap_cents' => 'integer', 'no_invoice_request_cap_cents' => 'integer', 'accept_up_to_cap' => 'boolean'];
    }
}
