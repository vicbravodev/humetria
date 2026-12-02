<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reminds a new person, from their company and in «usted», of their first day, the business day before it (criterio C-18).
 */
final class FirstDayReminder extends Notification implements MailBag
{
    public function __construct(
        private readonly CompanySummary $company,
        private readonly ?string $name,
        private readonly string $day,
        private readonly string $portalUrl,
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
            ->subject("Su primer día es el {$this->day}")
            ->greeting($this->name === null ? 'Hola' : "Hola, {$this->name}")
            ->line("Le recordamos que su primer día en {$this->company->tradeName} es el {$this->day}.")
            ->line('Si tiene dudas, consulte su portal.')
            ->action('Ver mi portal', $this->portalUrl);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
