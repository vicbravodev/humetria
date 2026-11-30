<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a new person, from their company and in «usted», that RH sent back one of their onboarding documents: which, why
 * and what to correct, with the way into their portal to hand in another.
 */
final class DocumentRejected extends Notification implements MailBag
{
    public function __construct(
        private readonly CompanySummary $company,
        private readonly ?string $name,
        private readonly string $document,
        private readonly string $reason,
        private readonly ?string $note,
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
        $message = (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject("Su documento «{$this->document}» necesita otra versión")
            ->greeting($this->name === null ? 'Hola' : "Hola, {$this->name}")
            ->line("{$this->company->tradeName} revisó su documento «{$this->document}» y no pudo aceptarlo. Motivo: {$this->reason}.");

        if ($this->note !== null) {
            $message->line("Qué debe corregir: {$this->note}");
        }

        return $message->line('Entre a su portal para subir otro. Los demás documentos que ya entregó se quedan como están.')
            ->action('Entrar a mi portal', $this->portalUrl);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
