<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the manager who asked, as "usted", that their requisition was approved or rejected, with the reason of a
 * rejection and the link of their own portal.
 */
final class RequisitionDecided extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly CompanySummary $company,
        private readonly string $name,
        private readonly string $jobTitle,
        private readonly bool $approved,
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
        $answer = $this->approved ? 'aprobada' : 'rechazada';
        $mail = (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])->subject("Su requisición fue {$answer}")->greeting("Hola, {$this->name}")
            ->line($this->approved ? "Su requisición de {$this->jobTitle} fue aprobada. RH ya prepara la vacante." : "Su requisición de {$this->jobTitle} fue rechazada.");

        if (! $this->approved && $this->note !== null) {
            $mail->line("Motivo: {$this->note}");
        }

        return $mail->action('Ir a mi portal', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
