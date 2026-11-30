<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The link that confirms the address a company's people's replies will reach («Configuración › Marca»): sent to that very
 * address, in Humetría's name (a notification of Tenancy: SendAsCompany leaves it the platform's), so whoever reads it
 * learns which company asked and that nothing happens unless they confirm. Queued encrypted: it carries a signed link.
 */
final class ConfirmReplyToEmail extends Notification implements MailBag, ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(private readonly string $tradeName, public readonly string $link)
    {
        $this->afterCommit();
    }

    /** @return list<int> Seconds before the second and the third try. */
    public function backoff(): array
    {
        return [60, 300];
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
        return (new MailMessage)
            ->subject("Confirma el correo de respuesta de {$this->tradeName}")
            ->greeting('Hola')
            ->line("{$this->tradeName} quiere que las respuestas de su gente a sus correos de Humetría lleguen a esta dirección.")
            ->action('Confirmar dirección', $this->link)
            ->line('El enlace vale 7 días. Si no reconoces esta solicitud, ignora este correo: sin confirmar, nada llega aquí.');
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
