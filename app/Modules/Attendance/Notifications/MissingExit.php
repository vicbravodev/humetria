<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person, as «usted», that a day of theirs was left with no exit, and where to ask for the correction: their week. Never
 * a time. The address has no credential: they enter first. Essential, like the answer to a request to correct: it is about their
 * own record, and the hours of that day wait on it.
 */
final class MissingExit extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly string $name,
        private readonly CompanySummary $company,
        private readonly string $day,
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
            ->subject("No quedó registrada su salida del {$this->day}")
            ->greeting("Hola, {$this->name}")
            ->line("No quedó registrada su salida del {$this->day} en {$this->company->tradeName}. Si salió, puede pedir la corrección en su semana, en su portal.")
            ->action('Pedir corrección', $this->url)
            ->line('Este enlace es solo suyo: no lo comparta.');
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
