<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\InvoiceReading;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Support\CategorySuggestion;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Expenses\Support\ReceiptIntake;
use App\Modules\Tenancy\Contracts\CurrentTenant;

/**
 * Reads an invoice before the person keeps an expense with it (plan «Por enviar», §3; `POST invoices/read`): who issued
 * it, when, for how much and the category it falls in, once it is to the company and nobody of the company holds it.
 * Nothing is kept and no lock is taken, so the answer may change before the expense is kept, where it is checked again.
 */
final readonly class ReadInvoice
{
    public function __construct(private ReceiptIntake $intake, private CurrentTenant $tenant) {}

    /**
     * @param  string  $xml  the path of the invoice as it came
     *
     * @throws RequestRefused invoice_unreadable, invoice_other_company, invoice_used, invoice_pending or invoice_held
     */
    public function handle(string $xml, string $employeeId): InvoiceReading
    {
        $invoice = $this->intake->invoice(ReceiptFiles::bytesOf($xml), $employeeId);
        $this->intake->checkInvoice($this->tenant->id(), $invoice->uuid, $employeeId, []);

        return new InvoiceReading(
            issuerName: $invoice->issuerName,
            issuerRfc: $invoice->issuerRfc,
            issuedOn: $invoice->issuedOn,
            totalCents: $invoice->totalCents,
            categoryId: CategorySuggestion::for($invoice),
        );
    }
}
