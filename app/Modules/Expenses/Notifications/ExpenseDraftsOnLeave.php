<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Support\Mxn;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells HR or accounting, tuteando as the panel does, that a person left with expenses kept in «Por enviar» that they never
 * asked for (plan «Por enviar», §5, P4): how many, the total and the day they go, so the company can count them in what it
 * owes the person. Never what they were, their receipts or their amounts one by one.
 */
final class ExpenseDraftsOnLeave extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly CompanySummary $company,
        private readonly string $name,
        private readonly string $person,
        private readonly int $count,
        private readonly int $totalCents,
        private readonly CarbonImmutable $goneOn,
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
        $one = $this->count === 1;
        $expenses = $one ? '1 gasto' : "{$this->count} gastos";
        $total = Mxn::withCode($this->totalCents).($one ? '' : ' en total');
        $day = $this->goneOn->isoFormat('dddd D [de] MMMM');

        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company])
            ->subject("{$this->person} se dio de baja con {$expenses} por enviar")
            ->greeting("Hola, {$this->name}")
            ->line("{$this->person} se dio de baja y tenía {$expenses} en «Por enviar», por {$total}, que no llegó a pedir.")
            ->line(($one ? "Se borrará con sus comprobantes el {$day} y no se podrá recuperar." : "Se borrarán con sus comprobantes el {$day} y no se podrán recuperar.")
                .' Si la empresa le debe algo, tenlo en cuenta en su finiquito.')
            ->action('Abrir el panel', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
