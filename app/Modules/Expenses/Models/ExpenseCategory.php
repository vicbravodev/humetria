<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Expenses\ExpenseCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A category of expense of the company (diseño §5.2), with the prefixes of the SAT's product keys that suggest it when a
 * CFDI is read. Archived, never deleted: the lines that used it keep it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property list<string> $sat_prefixes
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'name', 'sat_prefixes', 'archived_at'])]
#[UseFactory(ExpenseCategoryFactory::class)]
final class ExpenseCategory extends Model
{
    /** @use HasFactory<ExpenseCategoryFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    protected $attributes = ['sat_prefixes' => '[]'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sat_prefixes' => 'array', 'archived_at' => 'immutable_datetime'];
    }
}
