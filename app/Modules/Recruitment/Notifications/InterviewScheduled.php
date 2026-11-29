<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The invitation to an interview, with its .ics attached, in the company's brand: to the candidate as «usted», in the
 * company's words and with their personal link; to an interviewer as «tú», with the page where they score it. A new time
 * says it takes the place of the invitation before.
 */
final class InterviewScheduled extends Notification implements MailBag
{
    private const string REPLACES = 'Esta invitación reemplaza la anterior.';

    private function __construct(private readonly MailMessage $message, public readonly string $ics)
    {
        $this->message->attachData($ics, 'entrevista.ics', ['mime' => 'text/calendar; method=REQUEST; charset=UTF-8']);
    }

    /**
     * @param  array{subject: string, body: string}  $template
     * @param  array<string, string>  $variables  by name, without braces: candidato, vacante, empresa
     * @param  list<string>  $details  when and where
     */
    public static function toCandidate(CompanySummary $company, array $template, array $variables, string $statusUrl, array $details, string $ics, bool $update): self
    {
        $template = $update ? ['subject' => "Nueva fecha: {$template['subject']}", 'body' => $template['body']] : $template;

        return new self(CandidateEmail::message($company, $template, $variables, $statusUrl, $update ? [self::REPLACES, ...$details] : $details), $ics);
    }

    /**
     * @param  array{candidate: string, vacancy: string}  $about
     * @param  list<string>  $details  when and where
     * @param  string|null  $url  the candidate's page in the panel; none for whoever scores from the portal
     */
    public static function toInterviewer(CompanySummary $company, array $about, array $details, ?string $url, string $ics, bool $update): self
    {
        $mail = (new MailMessage)->markdown('notifications::email', ['company' => $company])
            ->subject(($update ? 'Nueva fecha: entrevista' : 'Entrevista')." con {$about['candidate']} para {$about['vacancy']}")
            ->line("Entrevistas a {$about['candidate']} para {$about['vacancy']}.");

        foreach ($update ? [self::REPLACES, ...$details] : $details as $line) {
            $mail->line($line);
        }

        $mail->line(($url === null ? 'Al terminar, da tu evaluación desde tu portal.' : 'Al terminar, da tu evaluación desde la ficha del candidato.').' No verás las de los demás hasta mandar la tuya.');

        return new self($url === null ? $mail : $mail->action('Ver la ficha', $url), $ics);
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
