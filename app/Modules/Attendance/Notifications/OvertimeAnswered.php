<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person, as «usted», that RH reviewed overtime of their record, and where to see it: their week. Never which day, the
 * decision or the reason: that is read in their portal. The address has no credential: they enter first. Essential, like the
 * answer to a request to correct: it is about their own record.
 */
final class OvertimeAnswered extends Notification implements MailBag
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
            ->subject("{$this->company->tradeName} revisó sus horas extra")
            ->greeting("Hola, {$this->name}")
            ->line("{$this->company->tradeName} revisó horas extra de su registro de asistencia. Puede ver la respuesta en su semana, en su portal.")
            ->action('Ver mi semana', $this->url)
            ->line('Este enlace es solo suyo: no lo comparta.');
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
