<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a candidate still in the process, as «usted» and in the company's brand, that the vacancy closed. Each one is its
 * own job in the queue, so a mail server's hiccup retries that email alone. No personal link: the process ended.
 */
final class VacancyClosed extends Notification implements MailBag, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300];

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
