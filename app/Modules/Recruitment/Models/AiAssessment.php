<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\AiAssessmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What the AI read of a CV against each requirement of the vacancy, with the model that read it and who asked. It never
 * moves a stage nor decides an application.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $application_id
 * @property string $model
 * @property int $requested_by_user_id
 * @property list<array<string, mixed>> $verdicts
 * @property int $met_count
 * @property int $criteria_count
 * @property CarbonImmutable $created_at
 */
#[Fillable(['tenant_id', 'application_id', 'model', 'requested_by_user_id', 'verdicts', 'met_count', 'criteria_count'])]
#[UseFactory(AiAssessmentFactory::class)]
final class AiAssessment extends Model
{
    /** @use HasFactory<AiAssessmentFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    public const null UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requested_by_user_id' => 'integer',
            'verdicts' => 'array',
            'met_count' => 'integer',
            'criteria_count' => 'integer',
        ];
    }
}
