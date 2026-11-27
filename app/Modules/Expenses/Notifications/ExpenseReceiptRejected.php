<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Expenses\Support\Pesos;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person, as "usted", that accounting rejected one of their receipts, with the reason they are owed, and that they
 * can replace it or take it out. It links their own request in their portal.
 */
final class ExpenseReceiptRejected extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly CompanySummary $company,
        private readonly string $name,
        private readonly string $category,
        private readonly int $amountCents,
        private readonly string $reason,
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
            ->subject('Contabilidad rechazó un comprobante')
            ->greeting("Hola, {$this->name}")
            ->line("Contabilidad rechazó el comprobante de {$this->category} por ".Pesos::text($this->amountCents).'.')
            ->line("Motivo: {$this->reason}")
            ->line('Puede reemplazarlo o quitar ese gasto. Su solicitud sigue abierta.')
            ->action('Ver mi solicitud', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
