<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Jobs\SendInterviewInvitation;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Support\InterviewSlot;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Moves an interview to another time or place. Its sequence goes up, so the invitation everyone gets again (same UID) takes
 * the place of the one before in their calendar. Who interviews stays as it was. Not for an application out of the
 * process, nor for an interview someone already scored: that one took place.
 */
final readonly class RescheduleInterview
{
    private const string CANCELLED = 'Esta entrevista se canceló: agenda una nueva.';

    /**
     * @throws ValidationException on `date` when the interview may no longer move.
     */
    public function handle(Interview $interview, InterviewSlot $slot, int $by): Interview
    {
        if (Application::query()->whereKey($interview->application_id)->value('disposition') !== Disposition::Active) {
            throw ValidationException::withMessages(['date' => ScheduleInterview::NOT_SCHEDULABLE]);
        }

        if ($interview->cancelled_at !== null) {
            throw ValidationException::withMessages(['date' => self::CANCELLED]);
        }

        if (Scorecard::query()->where('interview_id', $interview->id)->whereNotNull('submitted_at')->exists()) {
            throw ValidationException::withMessages(['date' => 'Esta entrevista ya tiene evaluaciones enviadas: ya ocurrió y no se puede mover.']);
        }

        // The candidate's WhatsApp says «cambió la fecha»: a new place or link alone goes only by mail.
        $moved = ! $interview->starts_at->equalTo($slot->startsAt);

        // One UPDATE that raises the sequence in the database, so two changes at once never share one, and never moves one
        // cancelled since it was loaded. It clears the reminder: the day before its new date it is reminded again (C-20).
        if (Interview::query()->whereKey($interview->id)->whereNull('cancelled_at')->increment('sequence', 1, ['starts_at' => $slot->startsAt, 'ends_at' => $slot->endsAt, 'location' => $slot->location, 'meeting_url' => $slot->meetingUrl, 'reminded_at' => null]) !== 1) {
            throw ValidationException::withMessages(['date' => self::CANCELLED]);
        }

        $interview->refresh();

        Log::info('recruitment.interview_rescheduled', ['interview_id' => $interview->id, 'sequence' => $interview->sequence, 'by' => $by]);
        SendInterviewInvitation::toEveryone($interview, array_values(InterviewInterviewer::query()->where('interview_id', $interview->id)->get()->map(fn (InterviewInterviewer $interviewer): string => $interviewer->interviewer_key)->all()), $by, $moved);

        return $interview;
    }
}
