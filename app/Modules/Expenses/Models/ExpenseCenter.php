<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Expenses\ExpenseCenterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A work center where Gastos is on (diseño §5.7): only its people see it in their portal. A new center does not have it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $work_center_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'work_center_id'])]
#[UseFactory(ExpenseCenterFactory::class)]
final class ExpenseCenter extends Model
{
    /** @use HasFactory<ExpenseCenterFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * The ids of the work centers of the current company where Gastos is on.
     *
     * @return list<string>
     */
    public static function workCenterIds(): array
    {
        return array_values(self::query()->get(['work_center_id'])->map(fn (self $center): string => $center->work_center_id)->all());
    }
}
