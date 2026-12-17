<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells whoever asked for the PDF of the report for the authority, as "tú", that it is ready: the center and its folio, and
 * that it is downloaded from the report within 24 hours. Never the file nor a name of a person of the report.
 */
final class ReportPdfReady extends Notification implements MailBag, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @return list<int> Seconds before the second and the third try. */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function __construct(
        private readonly CompanySummary $company,
        private readonly string $workCenter,
        private readonly string $folio,
        private readonly string $url,
    ) {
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
        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company])
            ->subject('Tu PDF del reporte para la autoridad está listo')
            ->greeting('Tu PDF está listo')
            ->line("{$this->workCenter} · folio {$this->folio}")
            ->line('Descárgalo desde el reporte en las próximas 24 horas; después, genera otro.')
            ->action('Ir al reporte', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
