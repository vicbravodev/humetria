<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Recruitment\Enums\DataRequestType;
use App\Modules\Tenancy\Data\CompanySummary;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells whoever attends the privacy of candidates, in the panel's «tú», that one exercised a right over their data and which,
 * with the way to «Privacidad»: never who, nor what they wrote.
 */
final class DataRequestReceived extends Notification implements MailBag
{
    public function __construct(private readonly CompanySummary $company, private readonly CarbonImmutable $dueOn, private readonly string $privacyUrl, private readonly DataRequestType $type = DataRequestType::Access) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$subject, $line] = match ($this->type) {
            DataRequestType::Access => ['Un candidato pidió sus datos', 'Un candidato pidió una copia de sus datos personales desde su enlace de seguimiento.'],
            DataRequestType::Rectification => ['Un candidato pidió corregir sus datos', 'Un candidato pidió corregir sus datos personales desde su enlace de seguimiento.'],
            DataRequestType::Cancellation => ['Un candidato pidió borrar sus datos', 'Un candidato pidió que borren sus datos personales desde su enlace de seguimiento.'],
            DataRequestType::Opposition => ['Un candidato se opuso al uso de sus datos', 'Un candidato se opuso al uso de sus datos personales desde su enlace de seguimiento.'],
        };

        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company])->subject($subject)
            ->line($line)
            ->line('Tienes hasta el '.$this->dueOn->translatedFormat('j \d\e F \d\e Y').' para responder.')
            ->action('Atender en Privacidad', $this->privacyUrl);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
