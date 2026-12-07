<?php

declare(strict_types=1);

namespace App\Modules\Leave\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a person, as "usted", that their annual statement of vacations waits for their confirmation, with its link. */
final class StatementReady extends Notification implements MailBag
{
    public function __construct(private readonly string $url, private readonly CompanySummary $company, private readonly string $name) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject('Su constancia de vacaciones está lista')
            ->greeting("Hola, {$this->name}")
            ->line("Su constancia de vacaciones en {$this->company->tradeName} está lista. Puede revisarla y confirmar de recibida en su portal.")
            ->action('Ver mi constancia', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
