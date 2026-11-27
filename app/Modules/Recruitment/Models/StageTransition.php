<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Recruitment\Enums\StageType;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\StageTransitionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One move of an application between stages, with its own vacancy and source: the metrics read it even after the
 * application is deleted. It only takes inserts (a trigger of Postgres refuses the rest, but the emptying of
 * application_id).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $vacancy_id
 * @property string|null $application_id
 * @property StageType|null $from_type
 * @property StageType $to_type
 * @property string $source_id
 * @property string|null $actor_key
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $created_at
 */
#[Fillable(['tenant_id', 'vacancy_id', 'application_id', 'from_type', 'to_type', 'source_id', 'actor_key', 'occurred_at'])]
#[UseFactory(StageTransitionFactory::class)]
final class StageTransition extends Model
{
    /** @use HasFactory<StageTransitionFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    public const null UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_type' => StageType::class,
            'to_type' => StageType::class,
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
