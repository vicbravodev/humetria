<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Expenses\Support\Pesos;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone of accounting, tuteando as the panel does, that a request reached them: an advance whose money is to be
 * released, a reimbursement whose receipts are to be reviewed, or an advance the person cancelled that owes what was not
 * proven, to confirm its return. It says the kind and the amount, never the reason.
 */
final class ExpenseToRelease extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly CompanySummary $company,
        private readonly string $name,
        private readonly string $requester,
        private readonly string $kind,
        private readonly int $amountCents,
        private readonly bool $review,
        /** What the person owes of an advance they cancelled once given: it waits for accounting to confirm its return. */
        private readonly ?int $owedCents = null,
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

        if ($this->owedCents !== null) {
            $owed = Pesos::text($this->owedCents);

            return (new MailMessage)->markdown('notifications::email', ['company' => $this->company])
                ->subject("{$this->requester} canceló su anticipo y debe devolver {$owed}")
                ->greeting("Hola, {$this->name}")
                ->line("{$this->requester} canceló su {$what} y debe devolver {$owed}, lo que no se comprobó.")
                ->line('Confirma la devolución cuando la recibas. La plataforma no mueve dinero.')
                ->action('Ver anticipo', $this->url);
        }

        return (new MailMessage)->markdown('notifications::email', ['company' => $this->company])
            ->subject($this->review ? "Revisa el {$what} de {$this->requester}" : "Libera el {$what} de {$this->requester}")
            ->greeting("Hola, {$this->name}")
            ->line($this->review
                ? "Su línea de mando aprobó el {$what} de {$this->requester}. Te toca revisar sus comprobantes."
                : "Su línea de mando aprobó el {$what} de {$this->requester}. Te toca liberar el dinero o rechazarlo.")
            ->action($this->review ? 'Revisar comprobantes' : 'Ver solicitud', $this->url);
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
