<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person of the staff that someone who asked for a demo wrote by WhatsApp. It names the company only and opens the
 * conversation: never the message nor the phone.
 */
final class NewConversationMessage extends Notification implements MailBag, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @return list<int> Seconds before the second and the third try. */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function __construct(private readonly string $company, private readonly string $conversationId) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->markdown('notifications::email', ['company' => null, 'formal' => false])
            ->subject("Mensaje nuevo de {$this->company}")
            ->greeting('Hola')
            ->line("Tienes un mensaje nuevo de {$this->company} en Conversaciones.")
            ->line('Sale un solo aviso por conversación hasta que alguien la abra.')
            ->action('Abrir la conversación', route('conversations.open', $this->conversationId));
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
