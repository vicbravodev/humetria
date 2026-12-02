<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Support\Settlement;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Support\Mxn;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person, as "usted", that their request was rejected, with the reason they are owed, that the money of their
 * advance was released, that every receipt of their reimbursement was accepted, that their reimbursement was paid, that
 * the proof of their advance was accepted (or they cancelled it) and how much they owe, or that their advance was settled
 * (what they returned, what was missing). It links their own request in their portal.
 */
final class ExpenseDecided extends Notification implements MailBag
{
    public function __construct(
        private readonly string $url,
        private readonly CompanySummary $company,
        private readonly string $name,
        private readonly RequestKind $kind,
        private readonly int $amountCents,
        private readonly RequestStatus $status,
        private readonly ?string $reason,
        private readonly Settlement $settlement = new Settlement,
        private readonly bool $cancelled = false,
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
        $what = mb_strtolower($this->kind->label()).' de '.Mxn::withCode($this->amountCents);
        $paid = $this->status === RequestStatus::Settled && $this->kind === RequestKind::Reimbursement;
        $owes = $this->settlement->owedCents !== null;
        // Owing all of it; and nothing spent when the person said so, not when what they spent the company paid (C-27).
        $all = $owes && $this->settlement->owedCents >= $this->amountCents;
        $unspent = $owes && $this->settlement->nothingSpent;
        $mail = (new MailMessage)->markdown('notifications::email', ['company' => $this->company, 'formal' => true])
            ->subject(match (true) {
                $this->status === RequestStatus::Released => 'Su anticipo fue liberado',
                $paid => 'Su reembolso fue pagado',
                $this->status === RequestStatus::Settled => 'Su anticipo quedó liquidado',
                $all => 'Debe devolver su anticipo',
                $owes => 'Debe devolver parte de su anticipo',
                $this->status === RequestStatus::Approved => 'Su reembolso fue aprobado',
                default => 'Su solicitud fue rechazada',
            })
            ->greeting("Hola, {$this->name}")
            ->line(match (true) {
                $this->status === RequestStatus::Released => "Contabilidad liberó su {$what}. Guarde sus comprobantes para comprobarlo.",
                $paid => 'Contabilidad registró el pago de '.($this->settlement->recognizedCents === null ? '' : Mxn::withCode($this->settlement->recognizedCents).' de ')."su {$what}.",
                $this->status === RequestStatus::Settled => 'Su '.$what.' quedó liquidado.',
                $owes && $this->cancelled => "Usted canceló su {$what}. Debe devolver ".Mxn::withCode($this->settlement->owedCents ?? 0).'.',
                $unspent => "Registramos que no gastó su {$what}. Debe devolver ".Mxn::withCode($this->settlement->owedCents ?? 0).'.',
                $owes => "Contabilidad aceptó la comprobación de su {$what}. Debe devolver ".Mxn::withCode($this->settlement->owedCents ?? 0).'.',
                $this->status === RequestStatus::Approved && $this->settlement->recognizedCents !== null => 'Contabilidad aceptó '.Mxn::withCode($this->settlement->recognizedCents)." de su {$what}: un comprobante pasaba del tope de su política y se aceptó hasta el tope. Queda pendiente su pago.",
                $this->status === RequestStatus::Approved => "Contabilidad aceptó los comprobantes de su {$what}. Queda pendiente su pago.",
                default => "Su solicitud de {$what} fue rechazada.",
            });

        foreach ($this->details() as $line) {
            $mail->line($line);
        }

        return $mail->action('Ver mi solicitud', $this->url);
    }

    /**
     * What follows: the reason of a rejection, or how the money of an advance stands.
     *
     * @return list<string>
     */
    private function details(): array
    {
        return array_values(array_filter([
            $this->reason === null ? null : "Motivo: {$this->reason}",
            $this->settlement->owedCents === null ? null : 'Contabilidad confirmará cuando lo reciba.',
            $this->settlement->returnedCents === null ? null : 'Contabilidad confirmó que devolvió '.Mxn::withCode($this->settlement->returnedCents).'.',
            $this->settlement->missingCents === null ? null : 'Faltaron '.Mxn::withCode($this->settlement->missingCents).': se los reembolsaremos en una solicitud aparte. Le avisaremos cuando esté aprobada.',
        ]));
    }

    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }
}
