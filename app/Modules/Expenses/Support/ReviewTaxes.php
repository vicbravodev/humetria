<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Models\ExpenseLine;
use App\Support\Mxn;

/**
 * What accounting sees of the taxes of an invoice in the review (the card and «ver en grande»): its subtotal and discount,
 * the IVA by rate with its base, IEPS, what was withheld (a minus), the local taxes by their name, the TUA and the other
 * charges of an airline (already inside the concepts), how it was paid, its use, and the notices that apply (C-23 to C-25).
 * Amounts as the form writes them («611.20»); nothing without an invoice read so.
 *
 * @phpstan-import-type Notice from InvoiceWarnings
 *
 * @phpstan-type TaxRow array{label: string, amount: string, base: string|null}
 * @phpstan-type Taxes array{rows: list<TaxRow>, payment: list<array{label: string, value: string}>, notices: list<string>}
 */
final class ReviewTaxes
{
    /**
     * @param  list<Notice>  $daily  the notices of the caps of a day this line adds to (InvoiceWarnings::daily)
     * @return Taxes|null
     */
    public static function of(ExpenseLine $line, array $daily, bool $isrCaps): ?array
    {
        $invoice = $line->breakdown();

        if ($invoice === null) {
            return null;
        }

        $taxes = InvoiceTaxes::of($invoice);
        $charges = implode(', ', array_column($invoice->charges, 'code'));
        $row = fn (string $label, int $cents, ?int $base = null): array => ['label' => $label, 'amount' => Mxn::plain($cents), 'base' => $base === null ? null : Mxn::plain($base)];
        $rows = [
            $invoice->subtotalCents === null ? null : $row('Subtotal', $invoice->subtotalCents),
            $invoice->discountCents === null ? null : $row('Descuento', -$invoice->discountCents),
            ...array_map(fn (array $vat): array => $vat['amount'] === null ? $row($vat['label'], $vat['base']) : $row($vat['label'], $vat['amount'], $vat['base']), $taxes->ivaLines),
            $taxes->ieps === 0 ? null : $row('IEPS', $taxes->ieps),
            $taxes->isrWithheld === 0 ? null : $row('ISR retenido', -$taxes->isrWithheld),
            $taxes->ivaWithheld === 0 ? null : $row('IVA retenido', -$taxes->ivaWithheld),
            $taxes->iepsWithheld === 0 ? null : $row('IEPS retenido', -$taxes->iepsWithheld),
            ...array_map(fn (array $local): array => $local['kind'] === 'transferred' ? $row($local['name'] ?: 'Impuesto local', $local['amount']) : $row(($local['name'] ?: 'Impuesto local').' (retenido)', -$local['amount']), $taxes->localLines),
            $invoice->tuaMicros === null ? null : $row('TUA (ya en los conceptos)', $taxes->tua),
            $invoice->otherChargesMicros === null ? null : $row(trim("Otros cargos {$charges}").' (ya en los conceptos)', $taxes->otherCharges),
        ];

        return [
            'rows' => array_values(array_filter($rows)),
            'payment' => array_values(array_filter([
                ['label' => 'Forma de pago', 'value' => SatCatalogs::paymentForm($invoice->paymentForm)],
                ['label' => 'Método de pago', 'value' => SatCatalogs::paymentMethod($invoice->paymentMethod)],
                ['label' => 'Uso del CFDI', 'value' => SatCatalogs::use($invoice->use)],
            ], fn (array $fact): bool => $fact['value'] !== null)),
            'notices' => array_column([...InvoiceWarnings::of($invoice, $line->cfdi_total_cents ?? 0, $isrCaps, $line->paid_with), ...$daily], 'text'),
        ];
    }
}
