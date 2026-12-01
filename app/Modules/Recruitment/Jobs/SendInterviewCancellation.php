<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Notifications\InterviewCancelled;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Recruitment\Support\CandidateWhatsApp;
use App\Modules\Recruitment\Support\IcsInvite;
use App\Modules\Recruitment\Support\InterviewRecipients;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * The cancellation of an interview to one person, as its invitation went (SendInterviewInvitation): the candidate by mail
 * and then by WhatsApp (`interview_cancelled_v1`), while in the process, not blocked and with an email; an interviewer only
 * by mail. Both mails carry the .ics CANCEL of the same event.
 */
final class SendInterviewCancellation implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /**
     * @param  string  $recipient  SendInterviewInvitation::CANDIDATE or the key of an interviewer
     * @param  int  $organizerId  the member who cancelled it: their email goes as the organizer of the event
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $interviewId,
        public readonly string $recipient,
        public readonly int $organizerId,
    ) {}

    /**
     * One job for the candidate and one for each interviewer.
     *
     * @param  list<string>  $interviewerKeys
     */
    public static function toEveryone(Interview $interview, array $interviewerKeys, int $organizerId): void
    {
        foreach ([SendInterviewInvitation::CANDIDATE, ...$interviewerKeys] as $recipient) {
            self::dispatch($interview->tenant_id, $interview->id, $recipient, $organizerId);
        }
    }

    public function handle(Companies $companies, Members $members, InterviewRecipients $recipients, CandidateLinks $links, CandidateWhatsApp $whatsApp): void
    {
        $company = $companies->enter($this->tenantId);
        $loaded = $recipients->load($this->interviewId);

        if ($loaded === null) {
            return;
        }

        [$interview, $application, $candidate, $vacancy] = $loaded;
        $organizer = $members->find($this->organizerId)->email ?? config()->string('mail.from.address');
        $ics = fn (string $to): string => IcsInvite::for($interview, $organizer, $to, "Entrevista para {$vacancy->title} en {$company->tradeName}");
        $details = SendInterviewInvitation::details($interview);

        if ($this->recipient === SendInterviewInvitation::CANDIDATE) {
            $email = $recipients->candidateEmail($application, $candidate);
            if ($email !== null) {
                Notification::route('mail', $email)->notify(InterviewCancelled::toCandidate($company, $candidate->name, $vacancy->title, $links->issue($candidate), $details, $ics($email)));
                $day = PortalNotice::day($interview->starts_at->setTimezone(config()->string('app.display_timezone')));
                $whatsApp->send($candidate, 'interview_cancelled_v1', [$company->tradeName, $vacancy->title, $day]);
            }

            return;
        }

        $email = $recipients->interviewerEmail($this->recipient, 'recruitment.interview_cancellation_skipped', $interview->id);

        if ($email !== null) {
            Notification::route('mail', $email)->notify(InterviewCancelled::toInterviewer($company, ['candidate' => $candidate->name, 'vacancy' => $vacancy->title], $details, $ics($email)));
        }
    }
}
