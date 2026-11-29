<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Expenses\ExpenseProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A project or client of the company that a request may name (diseño §5.2). Archived, never deleted: the requests that
 * named it keep it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'name', 'archived_at'])]
#[UseFactory(ExpenseProjectFactory::class)]
final class ExpenseProject extends Model
{
    /** @use HasFactory<ExpenseProjectFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['archived_at' => 'immutable_datetime'];
    }
}
