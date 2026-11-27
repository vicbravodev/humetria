<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Expenses\Support\Pesos;
use App\Modules\Tenancy\Data\CompanySummary;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person, as "usted", that the proof of their advance is due on its day (diseño §5.6), or that the day went by
 * without it and accounting will record how it is resolved. It links their advance in their portal; never its reason.
 */
final class ExpenseProofReminder extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly CompanySummary $company,
        private readonly string $name,
        private readonly int $amountCents,
        private readonly CarbonImmutable $dueOn,
        private readonly bool $overdue,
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
        $what = 'anticipo de '.Pesos::text($this->amountCents);
        $day = $this->dueOn->isoFormat('dddd D [de] MMMM');

        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject($this->overdue ? 'Su anticipo venció sin comprobar' : 'Compruebe su anticipo antes del '.$day)
            ->greeting("Hola, {$this->name}")
            ->line($this->overdue
                ? "El plazo para comprobar su {$what} venció el {$day}. Contabilidad registrará cómo se resuelve: devolución, descuento por nómina o como ingreso suyo."
                : "Su {$what} debe comprobarse a más tardar el {$day}. Suba sus comprobantes desde su portal.")
            ->line($this->overdue ? 'Si tiene sus comprobantes, súbalos cuanto antes.' : 'Lo que no compruebe se deberá devolver.')
            ->action('Ver mi anticipo', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
