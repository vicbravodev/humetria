<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Surveys\SurveyVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A numbered version of a survey: its sections, questions, rules and fields as one definition. Editable until the first
 * application of it launches, which freezes it; a change then goes into a new version.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $survey_id
 * @property int $number
 * @property array<array-key, mixed> $definition
 * @property CarbonImmutable|null $frozen_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read int|null $applications_count
 */
#[Table('survey_versions')]
#[Fillable(['tenant_id', 'survey_id', 'number', 'definition', 'frozen_at'])] // @pest-mutate-ignore: RemoveArrayItem
#[UseFactory(SurveyVersionFactory::class)]
final class SurveyVersion extends Model
{
    /** @use HasFactory<SurveyVersionFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    public function isFrozen(): bool
    {
        return $this->frozen_at !== null;
    }

    /**
     * @return BelongsTo<Survey, $this>
     */
    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    /**
     * @return HasMany<Application, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'version_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['number' => 'integer', 'definition' => 'array', 'frozen_at' => 'immutable_datetime'];
    }
}
