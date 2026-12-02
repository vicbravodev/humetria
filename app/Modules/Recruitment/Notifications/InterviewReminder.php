<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reminds a candidate, as «usted» and in the company's brand, of their interview tomorrow (C-20), with when and where and
 * their personal link. Fixed words: the company does not write this one.
 */
final class InterviewReminder extends Notification implements MailBag
{
    /**
     * @param  list<string>  $details  when and where it is
     */
    public function __construct(
        private readonly CompanySummary $company,
        private readonly string $candidate,
        private readonly string $vacancy,
        private readonly string $hour,
        private readonly string $statusUrl,
        private readonly array $details,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return CandidateEmail::message($this->company, [
            'subject' => 'Recordatorio: su entrevista para {{vacante}} es mañana',
            'body' => "Hola, {{candidato}}:\n\nLe recordamos su entrevista para {{vacante}} en {{empresa}} mañana a las {{hora}}.",
        ], ['candidato' => $this->candidate, 'vacante' => $this->vacancy, 'empresa' => $this->company->tradeName, 'hora' => $this->hour], $this->statusUrl, $this->details);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
