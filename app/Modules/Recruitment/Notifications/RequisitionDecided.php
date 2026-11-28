<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the manager who asked, as "usted", that their requisition was approved or rejected, with the reason of a
 * rejection, or that RH asks for a change before answering it, with what to change; and the link of their own portal.
 */
final class RequisitionDecided extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly CompanySummary $company,
        private readonly string $name,
        private readonly string $jobTitle,
        private readonly RequisitionStatus $status,
        private readonly ?string $note,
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
        $mail = (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])->greeting("Hola, {$this->name}");

        if ($this->status === RequisitionStatus::ChangesRequested) {
            $mail->subject('Le piden un cambio en su requisición')->line("RH le pide un cambio en su requisición de {$this->jobTitle} antes de responderla.")->line("Lo que pide: {$this->note}");

            return $mail->action('Ver mi requisición', $this->url);
        }

        $approved = $this->status === RequisitionStatus::Approved;
        $mail->subject($approved ? 'Su requisición fue aprobada' : 'Su requisición fue rechazada')
            ->line($approved ? "Su requisición de {$this->jobTitle} fue aprobada. RH ya prepara la vacante." : "Su requisición de {$this->jobTitle} fue rechazada.");

        if (! $approved && $this->note !== null) {
            $mail->line("Motivo: {$this->note}");
        }

        return $mail->action('Ir a mi portal', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
