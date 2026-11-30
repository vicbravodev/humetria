<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Models;

use App\Concerns\BelongsToCurrentTenant;
use Database\Factories\Surveys\AnonymousResponseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person's answers to an anonymous survey, with no way back to them: no employee, invitation, token or device, and
 * no timestamps, since when it was answered would tell who answered. The group is the coarse one copied from the
 * invitation (none by open link), and the open texts are not here. Insert-only: a trigger rejects updates, deletes and
 * truncates.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $application_id
 * @property string|null $work_center_id
 * @property string|null $area_id
 * @property string|null $tenure_band
 * @property array<string, mixed> $answers
 */
#[Table('survey_responses')]
#[Fillable(['tenant_id', 'application_id', 'work_center_id', 'area_id', 'tenure_band', 'answers'])] // @pest-mutate-ignore: RemoveArrayItem
#[WithoutTimestamps]
#[UseFactory(AnonymousResponseFactory::class)]
final class AnonymousResponse extends Model
{
    /** @use HasFactory<AnonymousResponseFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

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
        return ['answers' => 'array'];
    }
}
