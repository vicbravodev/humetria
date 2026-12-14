<?php

declare(strict_types=1);

namespace App\Modules\Organization\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The daily email to whoever manages the organization with the requests that came by a link since the day before: how many,
 * by work center, and how many wait in all. Never a person's name: those are opened in the panel.
 */
final class SignupRequestsDigest extends Notification implements MailBag, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @return list<int> Seconds before the second and the third try. */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * @param  int  $new  the requests that came since the day before, what the subject counts
     * @param  list<string>  $lines
     */
    public function __construct(
        private readonly CompanySummary $company,
        private readonly ?string $name,
        private readonly int $new,
        private readonly array $lines,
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
        $mail = (new MailMessage)->markdown('notifications::email', [
            'company' => $this->company,
            'reason' => "Lo recibes porque administras la organización en {$this->company->tradeName}.",
        ])
            ->subject(trans_choice('{1} :count solicitud de alta nueva|[2,*] :count solicitudes de alta nuevas', $this->new))
            ->greeting($this->name === null ? 'Hola' : "Hola, {$this->name}");

        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action('Abrir el panel', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::CAMPAIGN;
    }
}
