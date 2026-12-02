<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * An interview was cancelled (C-19), with the .ics that takes it off the calendar, in the company's brand: to the candidate
 * as «usted», with their personal link; to an interviewer as «tú». Fixed words: the company does not write this one.
 */
final class InterviewCancelled extends Notification implements MailBag
{
    private function __construct(private readonly MailMessage $message, public readonly string $ics)
    {
        $this->message->attachData($ics, 'entrevista.ics', ['mime' => 'text/calendar; method=CANCEL; charset=UTF-8']);
    }

    /**
     * @param  list<string>  $details  when and where it was
     */
    public static function toCandidate(CompanySummary $company, string $candidate, string $vacancy, string $statusUrl, array $details, string $ics): self
    {
        return new self(CandidateEmail::message($company, [
            'subject' => 'Entrevista cancelada: {{vacante}}',
            'body' => "Hola, {{candidato}}:\n\n{{empresa}} canceló su entrevista para {{vacante}}. Le avisaremos si hay una nueva fecha.",
        ], ['candidato' => $candidate, 'vacante' => $vacancy, 'empresa' => $company->tradeName], $statusUrl, $details), $ics);
    }

    /**
     * @param  array{candidate: string, vacancy: string}  $about
     * @param  list<string>  $details  when and where it was
     */
    public static function toInterviewer(CompanySummary $company, array $about, array $details, string $ics): self
    {
        $mail = (new MailMessage)->markdown('notifications::email', ['company' => $company])
            ->subject("Cancelada: entrevista con {$about['candidate']} para {$about['vacancy']}")
            ->line("Se canceló tu entrevista con {$about['candidate']} para {$about['vacancy']}. El archivo adjunto la quita de tu calendario.");

        foreach ($details as $line) {
            $mail->line($line);
        }

        return new self($mail, $ics);
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->message;
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
