<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person, as «usted», that a week of their attendance is ready for them to confirm, and where: their week. Never its
 * hours: they are read in their portal. The address has no credential: they enter first. Essential, like the answer to a request
 * to correct: it is about their own record (criterio 5.2).
 */
final class WeekToConfirm extends Notification implements MailBag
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
            ->subject('Su semana de asistencia está lista para confirmar')
            ->greeting("Hola, {$this->name}")
            ->line("Su semana de asistencia en {$this->company->tradeName} está lista para que la confirme. Puede revisarla en su portal.")
            ->action('Confirmar semana', $this->url)
            ->line('Este enlace es solo suyo: no lo comparta.');
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
