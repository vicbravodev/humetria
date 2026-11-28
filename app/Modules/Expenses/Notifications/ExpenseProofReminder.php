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
 * without it (or with a rejected receipt not replaced) and accounting will record how it is resolved. It links their advance in their portal; never its reason.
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
        /** Overdue while it waits on the person to replace a rejected receipt: it was sent, so it is not «sin comprobar». */
        private readonly bool $replacing = false,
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

        [$subject, $first, $second] = match (true) {
            $this->overdue && $this->replacing => [
                'Su anticipo venció con un comprobante por reemplazar',
                "El plazo para comprobar su {$what} venció el {$day} y tiene un comprobante rechazado sin reemplazar.",
                'Reemplácelo o quítelo desde su portal cuanto antes; si no, contabilidad registrará cómo se resuelve: devolución, descuento por nómina o como ingreso suyo.',
            ],
            $this->overdue => [
                'Su anticipo venció sin comprobar',
                "El plazo para comprobar su {$what} venció el {$day}. Contabilidad registrará cómo se resuelve: devolución, descuento por nómina o como ingreso suyo.",
                'Si tiene sus comprobantes, súbalos cuanto antes.',
            ],
            default => [
                'Compruebe su anticipo antes del '.$day,
                "Su {$what} debe comprobarse a más tardar el {$day}. Suba sus comprobantes desde su portal.",
                'Lo que no compruebe se deberá devolver.',
            ],
        };

        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject($subject)
            ->greeting("Hola, {$this->name}")
            ->line($first)
            ->line($second)
            ->action('Ver mi anticipo', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
