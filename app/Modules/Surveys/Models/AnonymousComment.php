<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Models;

use App\Concerns\BelongsToCurrentTenant;
use Database\Factories\Surveys\AnonymousCommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An open text of an anonymous survey, stored on its own: nothing ties it to the response of the person who wrote it, to
 * a group or to any date. Insert-only, like the responses.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $application_id
 * @property string $question_key
 * @property string $body
 */
#[Table('survey_comments')]
#[Fillable(['tenant_id', 'application_id', 'question_key', 'body'])] // @pest-mutate-ignore: RemoveArrayItem
#[WithoutTimestamps]
#[UseFactory(AnonymousCommentFactory::class)]
final class AnonymousComment extends Model
{
    /** @use HasFactory<AnonymousCommentFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
