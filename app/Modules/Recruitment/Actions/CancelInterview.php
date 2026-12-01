<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Jobs\SendInterviewCancellation;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\Scorecard;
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
            // The row is locked first and the scorecards read in a statement of their own, which sees what a scorecard sent while
            // it waited committed (SubmitScorecard locks the same row): two cancellations, or a cancellation and a scorecard, never both go.
            $locked = Interview::query()->whereKey($interviewId)->lockForUpdate()->first(['id', 'cancelled_at']);

            if ($locked === null || $locked->cancelled_at !== null) {
                throw ValidationException::withMessages(['interview' => 'Esta entrevista ya se canceló.']);
            }

            if (Scorecard::query()->where('interview_id', $interviewId)->whereNotNull('submitted_at')->exists()) {
                throw ValidationException::withMessages(['interview' => 'Esta entrevista ya tiene evaluaciones enviadas: ya ocurrió y no se puede cancelar.']);
            }

            Interview::query()->whereKey($interviewId)->update(['cancelled_at' => now(), 'sequence' => DB::raw('sequence + 1')]);

            $interview = Interview::query()->findOrFail($interviewId);
            $this->audit->handle('recruitment.interview_cancelled', $interview, ['application_id' => $interview->application_id]);
            Log::info('recruitment.interview_cancelled', ['interview_id' => $interview->id, 'application_id' => $interview->application_id, 'by' => $by]);
            SendInterviewCancellation::toEveryone($interview, array_values(InterviewInterviewer::query()->where('interview_id', $interview->id)->get()->map(fn (InterviewInterviewer $interviewer): string => $interviewer->interviewer_key)->all()), $by);
        });
    }
}
