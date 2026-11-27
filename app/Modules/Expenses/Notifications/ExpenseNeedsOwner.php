<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Expenses\Support\Pesos;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the owner, tuteando as the panel does, that a request waits for accounting with nobody to decide it, or past the
 * business days of the company: they may decide in its place, and it stays in the audit trail. The kind and the amount,
 * never the reason.
 */
final class ExpenseNeedsOwner extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly CompanySummary $company,
        private readonly string $name,
        private readonly string $requester,
        private readonly string $kind,
        private readonly int $amountCents,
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
        $what = mb_strtolower($this->kind).' de '.Pesos::text($this->amountCents);

        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company])
            ->subject("Contabilidad no ha resuelto el {$what} de {$this->requester}")
            ->greeting("Hola, {$this->name}")
            ->line("El {$what} de {$this->requester} espera a contabilidad, y nadie de contabilidad lo ha resuelto a tiempo o puede hacerlo.")
            ->line('Como dueño puedes decidir en su lugar; queda en la bitácora.')
            ->action('Ver solicitud', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
