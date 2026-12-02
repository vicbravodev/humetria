<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Asks a new person, from their company and in «usted», to hand in the documents of their onboarding in their portal, once
 * their file opens (criterio C-17).
 */
final class OnboardingDocumentsRequested extends Notification implements MailBag
{
    public function __construct(
        private readonly CompanySummary $company,
        private readonly ?string $name,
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
            ->subject('Suba sus documentos de ingreso')
            ->greeting($this->name === null ? 'Hola' : "Hola, {$this->name}")
            ->line("{$this->company->tradeName} le pide que suba en su portal los documentos de su ingreso.")
            ->line('Ahí verá cuáles son y podrá subirlos desde su celular o su computadora.')
            ->action('Subir mis documentos', $this->portalUrl);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
