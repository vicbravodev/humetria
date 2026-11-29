<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person RH added by hand (a referral, a job fair, a CV that came by email), as «usted» and in the company's brand,
 * that they are in the process: the company's privacy notice in full with its version (LFPDPPP art. 15, at the first
 * contact when the data came by another way), whether an AI helps and that they can oppose it, and their personal link to
 * follow, withdraw or exercise their ARCO rights. The wording waits for Victor's review.
 */
final class AddedToProcess extends Notification implements MailBag
{
    public function __construct(
        private readonly CompanySummary $company,
        private readonly string $candidate,
        private readonly string $vacancy,
        private readonly ?string $privacyNotice,
        private readonly int $noticeVersion,
        private readonly bool $usesAi,
        private readonly string $statusUrl,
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
        $company = $this->company->tradeName;
        $mail = (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject("{$company} le agregó al proceso de {$this->vacancy}")
            ->greeting("Hola, {$this->candidate}")
            ->line("Recibimos sus datos por otro medio y le agregamos al proceso de {$this->vacancy} en {$company}. Antes de seguir, le compartimos nuestro aviso de privacidad (versión {$this->noticeVersion}).");

        foreach (preg_split('/\R\s*\R/u', trim($this->privacyNotice ?? '')) ?: [] as $paragraph) {
            if (trim($paragraph) !== '') {
                $mail->line(trim($paragraph));
            }
        }

        if ($this->usesAi) {
            $mail->line('Si no quiere que una herramienta de apoyo compare su CV con la vacante, puede oponerse a que revisen su CV con inteligencia artificial desde su enlace personal.');
        }

        return $mail->line('Desde su enlace puede seguir su postulación, retirarse o pedir sus datos.')
            ->action('Ver mi postulación', $this->statusUrl);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
