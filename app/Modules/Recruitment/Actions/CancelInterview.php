<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Jobs\SendInterviewCancellation;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\Scorecard;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Cancelar entrevista» (C-19): it stays for the record with its sequence up, so the cancellation everyone gets (same UID)
 * takes the event off their calendar. Once only, and never one someone already scored: that one took place.
 */
final readonly class CancelInterview
{
    public function __construct(private RecordAudit $audit) {}

    /**
     * @throws ValidationException on `interview` when it was cancelled already or already took place.
     */
    public function handle(string $interviewId, int $by): void
    {
        DB::transaction(function () use ($interviewId, $by): void {
            // One conditional UPDATE: two cancellations at once never both go through, nor one whose scorecard was sent.
            $cancelled = Interview::query()->whereKey($interviewId)->whereNull('cancelled_at')
                ->whereNotExists(fn (Builder $scorecards): Builder => $scorecards->from('scorecards')->whereColumn('scorecards.interview_id', 'interviews.id')->whereNotNull('submitted_at'))
                ->update(['cancelled_at' => now(), 'sequence' => DB::raw('sequence + 1')]);

            if ($cancelled !== 1) {
                throw ValidationException::withMessages(['interview' => Scorecard::query()->where('interview_id', $interviewId)->whereNotNull('submitted_at')->exists()
                    ? 'Esta entrevista ya tiene evaluaciones enviadas: ya ocurrió y no se puede cancelar.'
                    : 'Esta entrevista ya se canceló.']);
            }

            $interview = Interview::query()->findOrFail($interviewId);
            $this->audit->handle('recruitment.interview_cancelled', $interview, ['application_id' => $interview->application_id]);
            Log::info('recruitment.interview_cancelled', ['interview_id' => $interview->id, 'application_id' => $interview->application_id, 'by' => $by]);
            SendInterviewCancellation::toEveryone($interview, array_values(InterviewInterviewer::query()->where('interview_id', $interview->id)->get()->map(fn (InterviewInterviewer $interviewer): string => $interviewer->interviewer_key)->all()), $by);
        });
    }
}
