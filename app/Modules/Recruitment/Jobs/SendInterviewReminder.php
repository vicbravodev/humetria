<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Notifications\InterviewReminder;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Recruitment\Support\CandidateWhatsApp;
use App\Modules\Recruitment\Support\InterviewRecipients;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Reminds the candidate of their interview tomorrow (C-20): by mail and then by WhatsApp (`interview_reminder_v1`), while in
 * the process, not blocked and with an email. Nothing for one cancelled or moved since RemindInterviews marked it: its
 * «mañana a las …» would be wrong. Interviewers are not reminded.
 */
final class SendInterviewReminder implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $interviewId) {}

    public function handle(Companies $companies, InterviewRecipients $recipients, CandidateLinks $links, CandidateWhatsApp $whatsApp): void
    {
        $company = $companies->enter($this->tenantId);
        $loaded = $recipients->load($this->interviewId);

        if ($loaded === null || $loaded[0]->cancelled_at !== null || $loaded[0]->reminded_at === null) {
            return;
        }

        [$interview, $application, $candidate, $vacancy] = $loaded;
        $email = $recipients->candidateEmail($application, $candidate);

        if ($email === null) {
            return;
        }

        $hour = $interview->starts_at->setTimezone(config()->string('app.display_timezone'))->isoFormat('H:mm');
        Notification::route('mail', $email)->notify(new InterviewReminder($company, $candidate->name, $vacancy->title, $hour, $links->issue($candidate), SendInterviewInvitation::details($interview)));
        $whatsApp->send($candidate, 'interview_reminder_v1', [$vacancy->title, $company->tradeName, $hour]);
    }
}
