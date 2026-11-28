<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A new personal link to follow the applications, for a candidate who asked for it, as «usted» and in the company's brand. */
final class CandidateLink extends Notification implements MailBag
{
    public function __construct(private readonly CompanySummary $company, private readonly string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject("Su enlace para ver su postulación en {$this->company->tradeName}")
            ->line('Pidió un enlace nuevo para consultar su postulación. Sirve una sola vez y vence en 7 días.')
            ->action('Ver mi postulación', $this->url)
            ->line('Si usted no lo pidió, ignore este correo.');
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
