<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Expenses\ExpensePolicyCapFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The most a policy allows for one line of a category, in whole cents. A category without one has no cap.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $policy_id
 * @property string $category_id
 * @property int $max_cents
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'policy_id', 'category_id', 'max_cents'])]
#[UseFactory(ExpensePolicyCapFactory::class)]
final class ExpensePolicyCap extends Model
{
    /** @use HasFactory<ExpensePolicyCapFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['max_cents' => 'integer'];
    }
}
