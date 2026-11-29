<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person, as «usted», that RH answered their dispute of a week, and where to see the answer: their week. Never the
 * reason, the note or an hour: that is read in their portal. The address has no credential: they enter first. Essential, like
 * the answer to a request to correct: it answers something they asked about their own record.
 */
final class DisputeAnswered extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly string $name,
        private readonly CompanySummary $company,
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
        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject("{$this->company->tradeName} respondió la objeción a su semana")
            ->greeting("Hola, {$this->name}")
            ->line("{$this->company->tradeName} respondió la objeción que hizo a su semana de asistencia. Puede ver la respuesta en su semana, en su portal.")
            ->action('Ver respuesta', $this->url)
            ->line('Este enlace es solo suyo: no lo comparta.');
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
