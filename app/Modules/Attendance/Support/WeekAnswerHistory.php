<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\WeekAnswerEvent;
use App\Modules\Attendance\Models\WeekAnswer;
use App\Modules\Attendance\Models\WeeklyConfirmation;

/**
 * Keeps what happened to a person's answer about a week (criterio 5.4, «Lo que respondió cada persona»), after the row of the
 * week was changed: the row is only the current state and is cleared when the week goes back to pending, so each
 * confirmation, dispute, resolution and reopening is also written, insert-only, with who signed it and what the version of
 * the week was. Called inside the transaction of the change: both are written or neither. Never to a log: it holds the
 * person's reason and RH's note.
 */
final readonly class WeekAnswerHistory
{
    /** The week as the person just confirmed it. */
    public function confirmed(WeeklyConfirmation $week): WeekAnswer
    {
        return $this->write($week, WeekAnswerEvent::Confirmed, signed: true, digest: $week->digest);
    }

    /** The week as the person just disputed it, with their reason. */
    public function disputed(WeeklyConfirmation $week): WeekAnswer
    {
        return $this->write($week, WeekAnswerEvent::Disputed, signed: true, digest: $week->digest, reason: $week->reason);
    }

    /** RH's answer to a dispute: its note and who wrote it. */
    public function resolved(WeeklyConfirmation $week): WeekAnswer
    {
        return $this->write($week, WeekAnswerEvent::Resolved, note: $week->resolution_note, resolvedBy: $week->resolved_by);
    }

    /** The week went back to pending because what the person answered changed. */
    public function reopened(WeeklyConfirmation $week): WeekAnswer
    {
        return $this->write($week, WeekAnswerEvent::Reopened);
    }

    private function write(WeeklyConfirmation $week, WeekAnswerEvent $event, bool $signed = false, ?string $digest = null, ?string $reason = null, ?string $note = null, ?int $resolvedBy = null): WeekAnswer
    {
        return WeekAnswer::query()->create([
            'tenant_id' => $week->tenant_id,
            'employee_id' => $week->employee_id,
            'week_start' => $week->week_start->toDateString(),
            'event' => $event,
            'credential_id' => $signed ? $week->credential_id : null,
            'badge_id' => $signed ? $week->badge_id : null,
            'signature_id' => $signed ? $week->signature_id : null,
            'digest' => $digest,
            'reason' => $reason,
            'note' => $note,
            'resolved_by' => $resolvedBy,
        ]);
    }
}
