<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\SearchesText;
use Carbon\CarbonImmutable;
use Database\Factories\Surveys\IdentifiedResponseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The answers of an identified survey, texts included, by the person of the roster or by the name the person wrote
 * (exactly one of them), at most one per person and application. Read by person on purpose; an anonymous survey never
 * reads this table.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $application_id
 * @property string|null $employee_id
 * @property string|null $respondent_name
 * @property array<string, mixed> $answers
 * @property CarbonImmutable $submitted_at
 */
#[Table('survey_identified_responses')]
#[Fillable(['tenant_id', 'application_id', 'employee_id', 'respondent_name', 'answers', 'submitted_at'])] // @pest-mutate-ignore: RemoveArrayItem
#[WithoutTimestamps]
#[UseFactory(IdentifiedResponseFactory::class)]
final class IdentifiedResponse extends Model
{
    /** @use HasFactory<IdentifiedResponseFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, SearchesText;

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['answers' => 'array', 'submitted_at' => 'immutable_datetime'];
    }
}
