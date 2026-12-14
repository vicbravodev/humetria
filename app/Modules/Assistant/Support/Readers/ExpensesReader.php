<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Support\Readers;

use App\Modules\Assistant\Contracts\ComplianceReader;
use App\Modules\Assistant\Data\AssistantScope;
use App\Modules\Assistant\Data\ComplianceStatus;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Expenses\Contracts\ExpenseOverview;
use App\Modules\Expenses\Data\ExpenseSnapshot;
use App\Support\Mxn;

/**
 * Gastos by what waits for the company (accounting, or whoever pays): the advances overdue, to release and to return, the
 * requests in review and the reimbursements to pay, linked to the first tab that holds one. The requests still with their
 * managers are told but do not make it pending; this month's cancelled or unknown invoices and its largest category too,
 * and of the invoices accepted this month the IVA they break down, the retentions the company is to pay and the lodging tax
 * (C-26), and what the company paid this month with its card and its wallet (C-27). To accounting alone, how many of its
 * decisions it undid this month (C-29). Counts, a category of the catalog and those sums only: never who asked, why, an RFC
 * nor a folio.
 */
final readonly class ExpensesReader implements ComplianceReader
{
    public function __construct(private ExpenseOverview $expenses, private PanelLinks $links) {}

    public function status(AssistantScope $scope): ComplianceStatus
    {
        $now = $this->expenses->snapshot();
        $waiting = array_values(array_filter([
            $now->overdue === 0 ? null : trans_choice('{1} :count anticipo vencido sin comprobar|[2,*] :count anticipos vencidos sin comprobar', $now->overdue),
            $now->awaitingRelease === 0 ? null : trans_choice('{1} :count anticipo por liberar|[2,*] :count anticipos por liberar', $now->awaitingRelease),
            $now->inReview === 0 ? null : trans_choice('{1} :count solicitud por revisar|[2,*] :count solicitudes por revisar', $now->inReview),
            $now->toPay === 0 ? null : trans_choice('{1} :count reembolso por pagar|[2,*] :count reembolsos por pagar', $now->toPay),
            $now->toReturn === 0 ? null : trans_choice('{1} :count anticipo por devolver|[2,*] :count anticipos por devolver', $now->toReturn),
        ]));
        $tab = match (true) {
            $now->overdue > 0 => 'overdue',
            $now->awaitingRelease > 0 => 'release',
            $now->inReview > 0 => 'review',
            $now->toPay + $now->toReturn > 0 => 'pay',
            default => null,
        };
        $refused = $now->monthCfdiCancelled + $now->monthCfdiNotFound;
        $summary = implode(' ', array_filter([
            $waiting === [] ? 'No hay gastos por atender.' : 'Hay '.self::listed($waiting).'.',
            $now->awaitingManagers === 0 ? null : trans_choice('{1} :count solicitud sigue con su jefe.|[2,*] :count solicitudes siguen con sus jefes.', $now->awaitingManagers),
            $refused === 0 ? null : 'Este mes, '.trans_choice('{1} :count factura está cancelada o el SAT no la encuentra.|[2,*] :count facturas están canceladas o el SAT no las encuentra.', $refused),
            $now->monthByCategory === [] ? null : "Lo más comprobado del mes: {$now->monthByCategory[0]['category']}.",
            self::taxes($now),
            self::companyPaid($now),
            self::undone($scope->canSee('approve-expenses-accounting') ? $this->expenses->undoneThisMonth() : 0),
        ]));

        return $waiting === []
            ? new ComplianceStatus('expenses', 'Gastos', 'up_to_date', 'Al día', $summary, $this->links->expenseRequests($tab))
            : new ComplianceStatus('expenses', 'Gastos', 'pending', 'Pendiente', $summary, $this->links->expenseRequests($tab));
    }

    /** «En las 2 facturas aceptadas del mes: IVA desglosado $X MXN, retenciones por enterar $Y MXN e …», only what they have. */
    private static function taxes(ExpenseSnapshot $now): ?string
    {
        $parts = array_values(array_filter([
            $now->monthVatCents === 0 ? null : 'IVA desglosado '.Mxn::withCode($now->monthVatCents),
            $now->monthWithheldCents === 0 ? null : 'retenciones por enterar '.Mxn::withCode($now->monthWithheldCents),
            $now->monthLodgingTaxCents === 0 ? null : 'impuesto sobre hospedaje '.Mxn::withCode($now->monthLodgingTaxCents),
        ]));

        if ($parts === []) {
            return null;
        }

        return ($now->monthInvoices === 1 ? 'En la factura aceptada del mes: ' : "En las {$now->monthInvoices} facturas aceptadas del mes: ").self::listed($parts, ' e ').'.';
    }

    /** «De lo comprobado del mes, la empresa pagó $X MXN con su tarjeta y $Y MXN con su monedero, por conciliar …» (C-27), only what it paid. */
    private static function companyPaid(ExpenseSnapshot $now): ?string
    {
        $parts = array_values(array_filter([
            $now->monthCompanyCardCents === 0 ? null : Mxn::withCode($now->monthCompanyCardCents).' con su tarjeta',
            $now->monthCompanyWalletCents === 0 ? null : Mxn::withCode($now->monthCompanyWalletCents).' con su monedero, por conciliar con su estado de cuenta',
        ]));

        return $parts === [] ? null : 'De lo comprobado del mes, la empresa pagó '.self::listed($parts).'.';
    }

    /** «Este mes, contabilidad deshizo 2 de sus decisiones.» (C-29): a count alone, never what, whose, who nor why. */
    private static function undone(int $count): ?string
    {
        return $count === 0 ? null : "Este mes, contabilidad deshizo {$count} de sus decisiones.";
    }

    /** @param  non-empty-list<string>  $parts */
    private static function listed(array $parts, string $and = ' y '): string
    {
        $last = array_pop($parts);

        return $parts === [] ? $last : implode(', ', $parts).$and.$last;
    }
}
