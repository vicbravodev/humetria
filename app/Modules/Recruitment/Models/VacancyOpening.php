<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\VacancyOpeningFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One of the openings of a vacancy: open, filled by an application, or cancelled.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $vacancy_id
 * @property string $status
 * @property string|null $filled_by_application_id
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'vacancy_id', 'status', 'filled_by_application_id', 'closed_at'])]
#[UseFactory(VacancyOpeningFactory::class)]
final class VacancyOpening extends Model
{
    /** @use HasFactory<VacancyOpeningFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'closed_at' => 'immutable_datetime',
        ];
    }
}
