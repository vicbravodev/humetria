<?php

declare(strict_types=1);

namespace App\Modules\Leave\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a person, as "usted", the days of vacations of the year of service they completed, with the link of their vacations. */
final class DaysGranted extends Notification implements MailBag
{
    public function __construct(private readonly string $url, private readonly CompanySummary $company, private readonly string $name, private readonly int $days) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $days = $this->days === 1 ? '1 día' : "{$this->days} días";

        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject("Ya tiene {$days} de vacaciones")
            ->greeting("Hola, {$this->name}")
            ->line("Cumplió un año más de servicio en {$this->company->tradeName}: ya tiene {$days} de vacaciones disponibles. Puede consultarlos y pedirlos en su portal.")
            ->action('Ver mis vacaciones', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
