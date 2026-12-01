<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Notifications\InterviewScheduled;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Recruitment\Support\CandidateWhatsApp;
use App\Modules\Recruitment\Support\IcsInvite;
use App\Modules\Recruitment\Support\InterviewRecipients;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * The invitation of an interview to one person: the candidate («usted», the company's words, their personal link) or one
 * interviewer («tú»). Everything is read when it runs, so it carries the interview as it is now (its latest sequence), and
 * the candidate's link is issued here: no token waits in the queue. A candidate out of the process or blocked, a member
 * who left the company, an employee with no email, and an interview cancelled since get nothing.
 */
final class SendInterviewInvitation implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public const string CANDIDATE = 'candidate';

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /**
     * @param  string  $recipient  self::CANDIDATE or the key of an interviewer (`user:{id}`, `employee:{uuid}`)
     * @param  int  $organizerId  the member who scheduled it: their email goes as the organizer of the event
     * @param  bool  $whatsApp  false when only the place or the link changed: its template says «cambió la fecha»
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $interviewId,
        public readonly string $recipient,
        public readonly int $organizerId,
        public readonly bool $whatsApp = true,
    ) {}

    /**
     * One job for the candidate and one for each interviewer.
     *
     * @param  list<string>  $interviewerKeys
     * @param  bool  $whatsApp  whether the candidate also gets it by WhatsApp (an interviewer never does)
     */
    public static function toEveryone(Interview $interview, array $interviewerKeys, int $organizerId, bool $whatsApp = true): void
    {
        foreach ([self::CANDIDATE, ...$interviewerKeys] as $recipient) {
            self::dispatch($interview->tenant_id, $interview->id, $recipient, $organizerId, $whatsApp);
        }
    }

    public function handle(Companies $companies, Members $members, InterviewRecipients $recipients, CandidateLinks $links, CandidateWhatsApp $whatsApp): void
    {
        $company = $companies->enter($this->tenantId);
        $loaded = $recipients->load($this->interviewId);

        // One cancelled while this waited in the queue: a REQUEST now would put it back in their calendar.
        if ($loaded === null || $loaded[0]->cancelled_at !== null) {
            return;
        }

        [$interview, $application, $candidate, $vacancy] = $loaded;

        $organizer = $members->find($this->organizerId)->email ?? config()->string('mail.from.address');
        $ics = fn (string $to): string => IcsInvite::for($interview, $organizer, $to, "Entrevista para {$vacancy->title} en {$company->tradeName}");
        $details = self::details($interview);

        if ($this->recipient === self::CANDIDATE) {
            // A person of the company without an email gets no invitation: RH reaches them another way.
            $email = $recipients->candidateEmail($application, $candidate);
            if ($email !== null) {
                Notification::route('mail', $email)->notify(InterviewScheduled::toCandidate(
                    $company, CandidateEmail::template(EmailTemplate::Interview), ['candidato' => $candidate->name, 'vacante' => $vacancy->title, 'empresa' => $company->tradeName],
                    $links->issue($candidate), $details, $ics($email), $interview->sequence > 0,
                ));
                if ($this->whatsApp) {
                    $whatsApp->send($candidate, ...self::whatsApp($interview, $company->tradeName, $vacancy->title));
                }
            }

            return;
        }

        $this->toInterviewer($company, $recipients, $interview, $candidate->name, $vacancy->title, $details, $ics);
    }

    /**
     * @param  list<string>  $details
     * @param  Closure(string): string  $ics  the invitation, with whoever gets it as its attendee
     */
    private function toInterviewer(CompanySummary $company, InterviewRecipients $recipients, Interview $interview, string $candidate, string $vacancy, array $details, Closure $ics): void
    {
        $email = $recipients->interviewerEmail($this->recipient, 'recruitment.interview_invitation_skipped', $interview->id);

        if ($email === null) {
            return;
        }

        $url = str_starts_with($this->recipient, 'user:') ? route('tenant.recruitment.candidates.show', [$company->slug, Application::query()->whereKey($interview->application_id)->value('candidate_id'), 'application' => $interview->application_id]) : null;

        Notification::route('mail', $email)->notify(InterviewScheduled::toInterviewer($company, ['candidate' => $candidate, 'vacancy' => $vacancy], $details, $url, $ics($email), $interview->sequence > 0));
    }

    /**
     * The template and the words of the candidate's WhatsApp: the day and the hour in the company's clock, nothing of the place.
     *
     * @return array{string, list<string>}
     */
    private static function whatsApp(Interview $interview, string $company, string $vacancy): array
    {
        $at = $interview->starts_at->setTimezone(config()->string('app.display_timezone'));
        $when = [PortalNotice::day($at), $at->isoFormat('H:mm')];

        return $interview->sequence === 0
            ? ['interview_scheduled_v1', [$company, $vacancy, ...$when]]
            : ['interview_rescheduled_v1', [$vacancy, $company, ...$when]];
    }

    /**
     * When and where, in the company's clock: «Cuándo: martes 1 de diciembre de 2026, de 12:00 a 13:00 (hora de la Ciudad
     * de México).», then the place and the link it has.
     *
     * @return list<string>
     */
    public static function details(Interview $interview): array
    {
        $zone = config()->string('app.display_timezone');
        $local = fn (CarbonImmutable $at): CarbonImmutable => $at->setTimezone($zone);
        $day = $local($interview->starts_at)->translatedFormat('l j \\d\\e F \\d\\e Y');

        return [
            "Cuándo: {$day}, de {$local($interview->starts_at)->format('G:i')} a {$local($interview->ends_at)->format('G:i')} (hora de la Ciudad de México).",
            ...($interview->location === null ? [] : ['Dónde: '.rtrim($interview->location, '.').'.']),
            ...($interview->meeting_url === null ? [] : ["Enlace: {$interview->meeting_url}"]),
        ];
    }
}
