<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Recruitment\Enums\Recommendation;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\ScorecardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What one interviewer scored in one interview, question by question, and their overall call; independent of the others.
 * The notes are encrypted. It is fixed once sent.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $interview_id
 * @property string $interviewer_key
 * @property array<string, int> $scores
 * @property Recommendation $recommendation
 * @property string|null $notes
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'interview_id', 'interviewer_key', 'scores', 'recommendation', 'notes', 'submitted_at'])] // @pest-mutate-ignore: RemoveArrayItem
#[UseFactory(ScorecardFactory::class)]
final class Scorecard extends Model
{
    /** @use HasFactory<ScorecardFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * What an interviewer may read: the scorecards sent of the interviews where they already sent theirs (their own among
     * them); none of an interview they have not scored yet. Whoever reviews candidates without being on the interview reads
     * them all (CandidateProfile).
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, string $interviewerKey): void
    {
        $query->whereNotNull('submitted_at')->whereIn('interview_id', self::query()->select('interview_id')->where('interviewer_key', $interviewerKey)->whereNotNull('submitted_at'));
    }

    /**
     * Its notes for RH, as ruling R21 lets `$viewer` read them: always to whoever wrote them; to a member of the panel who
     * is not on the interview (RH, the hiring team); never to a co-interviewer, who reads only the scores and the call,
     * and never to a manager of the portal (`employee:`) but their own.
     */
    public function notesFor(string $viewer, bool $viewerOnInterview): ?string
    {
        return $viewer === $this->interviewer_key || (! $viewerOnInterview && str_starts_with($viewer, 'user:')) ? $this->notes : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scores' => 'array',
            'recommendation' => Recommendation::class,
            'notes' => 'encrypted',
            'submitted_at' => 'immutable_datetime',
        ];
    }
}
