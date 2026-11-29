<?php

declare(strict_types=1);

namespace App\Modules\Leave\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Warns a person, as "usted", that extra days of vacations of theirs expire soon (criterio C-14), with the link of their vacations. */
final class DaysExpiring extends Notification implements MailBag
{
    public function __construct(private readonly string $url, private readonly CompanySummary $company, private readonly string $name, private readonly int $days, private readonly CarbonImmutable $expiresOn) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $day = $this->expiresOn->isoFormat('D [de] MMMM');
        [$subject, $line] = $this->days === 1
            ? ["Su día adicional de vacaciones vence el {$day}", 'Tiene 1 día adicional de vacaciones que vence el']
            : ["Sus {$this->days} días adicionales de vacaciones vencen el {$day}", "Tiene {$this->days} días adicionales de vacaciones que vencen el"];

        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject($subject)
            ->greeting("Hola, {$this->name}")
            ->line("{$line} {$this->expiresOn->isoFormat('dddd D [de] MMMM')}. Puede pedirlos en su portal antes de esa fecha.")
            ->action('Ver mis vacaciones', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
