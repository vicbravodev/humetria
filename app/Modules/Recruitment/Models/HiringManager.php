<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\HiringManagerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A person of the company that RH enabled to act as hiring manager from the portal.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property int $enabled_by_user_id
 * @property CarbonImmutable $enabled_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'employee_id', 'enabled_by_user_id', 'enabled_at'])]
#[UseFactory(HiringManagerFactory::class)]
final class HiringManager extends Model
{
    /** @use HasFactory<HiringManagerFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled_by_user_id' => 'integer',
            'enabled_at' => 'immutable_datetime',
        ];
    }
}
