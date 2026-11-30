<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

/**
 * Gastos of a company as they stand: the requests with their managers, the advances to release, the requests in review,
 * the reimbursements to pay, the advances to return and the overdue ones (with what is owed or was given, in whole cents),
 * and this month (display time zone) what was proven, by category of the company's catalog, and its invoices the SAT
 * cancelled or does not know; and of the invoices accepted this month, how many, the IVA they break down, what they
 * withheld (federal and local, for the company to pay) and their lodging tax (C-26); and what the company paid of it with
 * its card and its wallet (C-27). Never a person, a reason, an RFC nor a
 * folio.
 */
final readonly class ExpenseSnapshot
{
    /**
     * @param  list<array{category: string, cents: int}>  $monthByCategory  the largest first
     */
    public function __construct(
        public int $awaitingManagers,
        public int $awaitingRelease,
        public int $inReview,
        public int $toPay,
        public int $toReturn,
        public int $toReturnCents,
        public int $overdue,
        public int $overdueCents,
        public int $monthProvenCents,
        public array $monthByCategory,
        public int $monthCfdiCancelled,
        public int $monthCfdiNotFound,
        public int $monthInvoices,
        public int $monthVatCents,
        public int $monthWithheldCents,
        public int $monthLodgingTaxCents,
        /** Of what was proven this month, what the company paid with its card and with its wallet (C-27): never owed to a person. */
        public int $monthCompanyCardCents,
        public int $monthCompanyWalletCents,
    ) {}
}
