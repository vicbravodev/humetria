<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Recruitment\Enums\CriterionKind;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\JobCriterionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A requirement of the profile of a vacancy, indispensable or only wanted: the ad, the interview kit and the assessment
 * of the AI are built from them.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $vacancy_id
 * @property string $text
 * @property CriterionKind $kind
 * @property int $position
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'vacancy_id', 'text', 'kind', 'position'])]
#[Table('job_criteria')]
#[UseFactory(JobCriterionFactory::class)]
final class JobCriterion extends Model
{
    /** @use HasFactory<JobCriterionFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => CriterionKind::class,
            'position' => 'integer',
        ];
    }
}
