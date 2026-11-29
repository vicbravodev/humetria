<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Recruitment\Enums\Disposition;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\ApplicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A candidate applying to a vacancy: the stage it is in, where it came from, its answers (encrypted) and what became of
 * it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $candidate_id
 * @property string $vacancy_id
 * @property string $pipeline_stage_id
 * @property string $source_id
 * @property string|null $employee_id
 * @property array<string, mixed>|null $answers
 * @property Disposition $disposition
 * @property string|null $rejection_reason_id
 * @property CarbonImmutable|null $disposed_at
 * @property int|null $disposed_by_user_id
 * @property CarbonImmutable|null $knockout_failed_at
 * @property CarbonImmutable $applied_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'candidate_id', 'vacancy_id', 'pipeline_stage_id', 'source_id', 'employee_id', 'answers', 'disposition', 'rejection_reason_id', 'disposed_at', 'disposed_by_user_id', 'knockout_failed_at', 'applied_at'])]
#[UseFactory(ApplicationFactory::class)]
final class Application extends Model
{
    /** @use HasFactory<ApplicationFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'answers' => 'encrypted:array',
            'disposition' => Disposition::class,
            'disposed_at' => 'immutable_datetime',
            'disposed_by_user_id' => 'integer',
            'knockout_failed_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
        ];
    }
}
