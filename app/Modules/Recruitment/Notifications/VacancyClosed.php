<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a candidate still in the process, as «usted» and in the company's brand, that the vacancy closed. No personal
 * link: the process ended.
 */
final class VacancyClosed extends Notification implements MailBag
{
    public function __construct(private readonly CompanySummary $company, private readonly string $candidate, private readonly string $vacancy) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject("La vacante {$this->vacancy} se cerró")
            ->greeting("Hola, {$this->candidate}")
            ->line("{$this->company->tradeName} cerró la vacante {$this->vacancy} y ya no seguirá con su proceso. Gracias por su interés y por el tiempo que nos dedicó.")
            ->line('Si en el futuro abrimos otra vacante que le interese, puede postularse de nuevo.');
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
