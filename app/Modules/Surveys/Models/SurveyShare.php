<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Models;

use App\Concerns\BelongsToCurrentTenant;
use Database\Factories\Surveys\SurveyShareFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member a survey is shared with: they see it and, with manage-surveys, manage it. It goes with the member's account.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $survey_id
 * @property int $user_id
 */
#[Table('survey_shares')]
#[Fillable(['tenant_id', 'survey_id', 'user_id'])] // @pest-mutate-ignore: RemoveArrayItem
#[WithoutTimestamps]
#[UseFactory(SurveyShareFactory::class)]
final class SurveyShare extends Model
{
    /** @use HasFactory<SurveyShareFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return BelongsTo<Survey, $this>
     */
    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer'];
    }
}
