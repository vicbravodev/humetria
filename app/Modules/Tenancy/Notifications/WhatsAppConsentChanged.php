<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Notifications;

use App\Models\User;
use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the owner that WhatsApp is paused until they accept the new words: meanwhile everything goes by mail. */
final class WhatsAppConsentChanged extends Notification implements MailBag, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @return list<int> Seconds before the second and the third try. */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function __construct(private readonly CompanySummary $company)
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => false])
            ->subject("WhatsApp está en pausa en {$this->company->tradeName}")
            ->greeting($notifiable instanceof User ? "Hola, {$notifiable->name}" : 'Hola')
            ->line('Actualizamos el texto que aceptas para escribirle a tu gente por WhatsApp: ahora cubre también los avisos de sus trámites. Mientras no lo aceptes, todo sale por correo.')
            ->action('Revisar Canales', route('tenant.channels.edit', ['tenant' => $this->company->slug]));
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
