<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells whoever approves requisitions, in the panel's «tú», that a manager asks for openings, with the link of the queue. */
final class RequisitionRequested extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly CompanySummary $company,
        private readonly string $manager,
        private readonly string $jobTitle,
        private readonly int $openings,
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
        $openings = $this->openings === 1 ? '1 plaza' : "{$this->openings} plazas";

        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company])->subject('Un jefe pide una plaza')
            ->line("{$this->manager} pide {$openings} de {$this->jobTitle}. Espera tu respuesta.")
            ->action('Ver requisiciones', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
