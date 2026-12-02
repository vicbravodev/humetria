<?php

declare(strict_types=1);

namespace App\Modules\Leave\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Leave\Support\RequestSummary;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person, as "usted", that RH cancelled their request, or that it was cancelled because its days went by unanswered,
 * with the address of their vacations in their own portal. It never says which leave it was (criterio C-22).
 */
final class RequestWithdrawn extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly CompanySummary $company,
        private readonly string $name,
        private readonly RequestSummary $request,
        private readonly bool $lapsed = false,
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
        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])->subject('Su solicitud fue cancelada')->greeting("Hola, {$this->name}")
            ->line($this->lapsed
                ? "Se canceló su solicitud de {$this->request->what()} {$this->request->span()}. Sus fechas pasaron sin que nadie la respondiera."
                : "Recursos Humanos canceló su solicitud de {$this->request->what()} {$this->request->span()}.")
            ->line('Si tiene dudas, hable con Recursos Humanos.')
            ->action('Ver mis vacaciones', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
