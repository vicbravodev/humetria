<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Jobs\SendInterviewInvitation;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Support\InterviewSlot;
use Illuminate\Support\Facades\Log;

/**
 * Moves an interview to another time or place. Its sequence goes up, so the invitation everyone gets again (same UID) takes
 * the place of the one before in their calendar. Who interviews stays as it was.
 */
final readonly class RescheduleInterview
{
    public function handle(Interview $interview, InterviewSlot $slot, int $by): Interview
    {
        // One UPDATE that raises the sequence in the database, so two changes at once never share one.
        $interview->increment('sequence', 1, ['starts_at' => $slot->startsAt, 'ends_at' => $slot->endsAt, 'location' => $slot->location, 'meeting_url' => $slot->meetingUrl]);

        Log::info('recruitment.interview_rescheduled', ['interview_id' => $interview->id, 'sequence' => $interview->sequence, 'by' => $by]);
        SendInterviewInvitation::toEveryone($interview, array_values(InterviewInterviewer::query()->where('interview_id', $interview->id)->get()->map(fn (InterviewInterviewer $interviewer): string => $interviewer->interviewer_key)->all()), $by);

        return $interview;
    }
}
