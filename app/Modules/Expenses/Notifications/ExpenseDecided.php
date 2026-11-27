<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Expenses\Support\Pesos;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person, as "usted", that their request was rejected, with the reason they are owed, or that the money of their
 * advance was released. It links their own request in their portal.
 */
final class ExpenseDecided extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly CompanySummary $company,
        private readonly string $name,
        private readonly string $kind,
        private readonly int $amountCents,
        private readonly bool $released,
        private readonly ?string $reason,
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
        $what = mb_strtolower($this->kind).' de '.Pesos::text($this->amountCents);
        $mail = (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject($this->released ? 'Su anticipo fue liberado' : 'Su solicitud fue rechazada')
            ->greeting("Hola, {$this->name}")
            ->line($this->released ? "Contabilidad liberó su {$what}. Guarde sus comprobantes para comprobarlo." : "Su solicitud de {$what} fue rechazada.");

        if (! $this->released && $this->reason !== null) {
            $mail->line("Motivo: {$this->reason}");
        }

        return $mail->action('Ver mi solicitud', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
