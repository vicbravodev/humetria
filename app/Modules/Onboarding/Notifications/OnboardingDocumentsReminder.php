<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reminds a new person, from their company and in «usted», how many documents of their onboarding they still owe (criterio
 * C-18).
 */
final class OnboardingDocumentsReminder extends Notification implements MailBag
{
    public function __construct(
        private readonly CompanySummary $company,
        private readonly ?string $name,
        private readonly int $owed,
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
        $documents = $this->owed === 1 ? '1 documento' : "{$this->owed} documentos";

        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject('Le faltan documentos de ingreso')
            ->greeting($this->name === null ? 'Hola' : "Hola, {$this->name}")
            ->line("Le faltan {$documents} para completar su ingreso a {$this->company->tradeName}.")
            ->line('Puede subirlos en su portal, desde su celular o su computadora.')
            ->action('Subir mis documentos', $this->portalUrl);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
