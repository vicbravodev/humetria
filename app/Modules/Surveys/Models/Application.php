<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use Carbon\CarbonImmutable;
use Database\Factories\Surveys\ApplicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time a survey is applied: a version of it, its dates (days in Mexico's time), how people enter, the values of its
 * fields, its audience and the minimum per group frozen when it launched. An open link is found by the hash of its token;
 * the encrypted token is there only to draw the QR again.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $survey_id
 * @property string $version_id
 * @property string $name
 * @property EntryChannel $entry
 * @property ApplicationStatus $status
 * @property CarbonImmutable $opens_on
 * @property CarbonImmutable $closes_on
 * @property array<array-key, mixed> $field_values
 * @property array<array-key, mixed> $audience
 * @property int|null $min_group the minimum of people per group frozen at launch; null in a draft
 * @property int|null $expected_count how many people it expects, only for the bar of answers against them
 * @property string|null $public_token_hash
 * @property string|null $public_token_encrypted
 * @property CarbonImmutable|null $reminded_on the day in Mexico RH last reminded it
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read int|null $answered_count only when counted so (SurveyPages)
 * @property-read int|null $invited_count only when counted so (SurveyPages)
 */
#[Table('survey_applications')]
#[Fillable(['tenant_id', 'survey_id', 'version_id', 'name', 'entry', 'status', 'opens_on', 'closes_on', 'field_values', 'audience', 'min_group', 'expected_count', 'public_token_hash', 'public_token_encrypted', 'reminded_on'])] // @pest-mutate-ignore: RemoveArrayItem
#[UseFactory(ApplicationFactory::class)]
final class Application extends Model
{
    /** @use HasFactory<ApplicationFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return BelongsTo<Survey, $this>
     */
    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    /**
     * @return BelongsTo<SurveyVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(SurveyVersion::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entry' => EntryChannel::class,
            'status' => ApplicationStatus::class,
            'opens_on' => 'immutable_date',
            'closes_on' => 'immutable_date',
            'reminded_on' => 'immutable_date',
            'field_values' => 'array',
            'audience' => 'array',
            'min_group' => 'integer',
            'expected_count' => 'integer',
        ];
    }
}
