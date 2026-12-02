<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reminds a candidate, as «usted» and in the company's brand, that their offer runs out soon (C-20), with their personal link
 * to answer it. Fixed words: the company does not write this one.
 */
final class OfferExpiring extends Notification implements MailBag
{
    /**
     * @param  string  $until  the day and the hour it runs out, in the company's clock
     */
    public function __construct(
        private readonly CompanySummary $company,
        private readonly string $candidate,
        private readonly string $vacancy,
        private readonly string $until,
        private readonly string $statusUrl,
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
            'subject' => 'Su propuesta para {{vacante}} vence pronto',
            'body' => "Hola, {{candidato}}:\n\nSu propuesta para {{vacante}} en {{empresa}} vence el {{fecha}}. Puede responderla con su enlace.",
        ], ['candidato' => $this->candidate, 'vacante' => $this->vacancy, 'empresa' => $this->company->tradeName, 'fecha' => $this->until], $this->statusUrl);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
