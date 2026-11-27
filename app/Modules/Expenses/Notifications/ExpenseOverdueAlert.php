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
 * Tells someone of accounting, tuteando as the panel does, that an advance went past its day without its proof (diseño
 * §5.6): it waits under «Vencidos» for them to record how it was resolved. The amount and the day, never the reason.
 */
final class ExpenseOverdueAlert extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly CompanySummary $company,
        private readonly string $name,
        private readonly string $requester,
        private readonly int $amountCents,
        private readonly CarbonImmutable $dueOn,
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

        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company])
            ->subject("Venció el {$what} de {$this->requester}")
            ->greeting("Hola, {$this->name}")
            ->line("El {$what} de {$this->requester} venció sin comprobar el {$this->dueOn->isoFormat('dddd D [de] MMMM')}.")
            ->line('Registra cómo se resolvió: devolución, descuento por nómina o como ingreso de la persona. La plataforma no mueve dinero.')
            ->action('Ver anticipo', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
