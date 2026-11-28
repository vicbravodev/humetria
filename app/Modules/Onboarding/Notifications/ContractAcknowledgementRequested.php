<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Asks a new person, from their company and in «usted», to read their contract in their portal and sign with their key the
 * acknowledgement that they received and read it; it does not stand for their signature on paper.
 */
final class ContractAcknowledgementRequested extends Notification implements MailBag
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
            ->subject('Lea su contrato y firme su acuse')
            ->greeting($this->name === null ? 'Hola' : "Hola, {$this->name}")
            ->line("{$this->company->tradeName} le pide que lea su contrato en su portal y firme, con su llave de acceso, el acuse de que lo recibió y lo leyó.")
            ->line('El acuse no sustituye su firma en papel: esa la hace con Recursos Humanos.')
            ->action('Leer mi contrato', $this->portalUrl);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
