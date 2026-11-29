<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells whoever attends the privacy of candidates, in the panel's «tú», that one asked for their data, with the way to «Privacidad»: never who. */
final class DataRequestReceived extends Notification implements MailBag
{
    public function __construct(private readonly CompanySummary $company, private readonly CarbonImmutable $dueOn, private readonly string $privacyUrl) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company])->subject('Un candidato pidió sus datos')
            ->line('Un candidato pidió una copia de sus datos personales desde su enlace de seguimiento.')
            ->line('Tienes hasta el '.$this->dueOn->translatedFormat('j \d\e F \d\e Y').' para responder.')
            ->action('Atender en Privacidad', $this->privacyUrl);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
