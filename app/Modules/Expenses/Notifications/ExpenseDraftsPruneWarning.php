<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Tenancy\Data\CompanySummary;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person, as "usted", that the expenses they keep to ask for later and have not changed in almost 90 days go on a
 * given day unless they ask for them or change them (plan «Por enviar», §5, P5). How many, and how many still wait for
 * their receipt; never what they were. It links their expenses in their portal.
 */
final class ExpenseDraftsPruneWarning extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly CompanySummary $company,
        private readonly string $name,
        private readonly int $count,
        private readonly int $withoutReceipt,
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
        $day = $this->goneOn->isoFormat('dddd D [de] MMMM');
        $one = $this->count === 1;
        $waiting = $this->withoutReceipt > 0 ? ", {$this->withoutReceipt} sin comprobante" : '';

        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject("Sus gastos por enviar se borrarán el {$day}")
            ->greeting("Hola, {$this->name}")
            ->line('Tiene '.($one ? '1 gasto' : "{$this->count} gastos")." en «Por enviar» sin cambios desde hace casi 90 días{$waiting}.")
            ->line($one
                ? "Si no lo pide ni lo cambia, se borrará el {$day} y no se podrá recuperar."
                : "Si no los pide ni los cambia, se borrarán el {$day} y no se podrán recuperar.")
            ->action('Ver mis gastos', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
