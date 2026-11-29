<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Support\Mxn;

/**
 * «Facturas para contabilidad» (C-26): one row per invoice of the lines the dashboard keeps (its period and filters), the
 * latest spent first, with what investigación §5.c lists and the notices in words, as DashboardCsv writes a spreadsheet
 * (BOM, commas, no formula). Only invoices still claimed: none of a receipt rejected or voided, so each invoice is once
 * (C-08). Amounts with a point and two decimals; the discount is empty when the invoice has none, and an invoice read before
 * its taxes were kept gives only what its line knows. Each says how it was paid: the company card's are not owed to the
 * person (C-27). The person, the description and why it went past the policy are
 * never in it.
 */
final readonly class InvoicesCsv
{
    public const array HEADER = [
        'UUID', 'Versión CFDI', 'Fecha', 'Serie', 'Folio', 'RFC emisor', 'Nombre emisor', 'Régimen emisor', 'Uso CFDI', 'Forma de pago', 'Método de pago', 'Moneda', // @pest-mutate-ignore: RemoveArrayItem
        'Subtotal', 'Descuento', 'Base IVA 16 %', 'IVA 16 %', 'Base IVA 8 %', 'IVA 8 %', 'Base IVA 0 %', 'Base exenta', 'No objeto de impuesto', 'IEPS trasladado', // @pest-mutate-ignore: RemoveArrayItem
        'Total trasladados federales', 'ISR retenido', 'IVA retenido', 'IEPS retenido', 'Total retenidos federales', 'Impuesto sobre hospedaje', 'Otros traslados locales', // @pest-mutate-ignore: RemoveArrayItem
        'Retenciones locales', 'TUA', 'Otros cargos aerolínea', 'Propina detectada', 'Permiso combustible', 'Total', 'Avisos', 'Otros impuestos (detalle)', 'Pagado con', 'Estado', 'Solicitud', // @pest-mutate-ignore: RemoveArrayItem
    ];

    private const array STATUS = ['pending' => 'Por revisar', 'accepted' => 'Aceptado']; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(private DashboardPages $pages) {}

    /**
     * Writes the whole file to `$out`.
     *
     * @param  array{filters: DashboardFilters, people: list<string>|null}  $scope
     * @param  resource  $out
     * @return int the rows written, the header aside
     */
    public function write(array $scope, $out): int
    {
        fwrite($out, "\u{FEFF}".DashboardCsv::line(self::HEADER));
        // ponytail: every invoice of the period is read at once, for the caps of a day across them; a company with tens of
        // thousands a period would read them by request.
        $lines = $this->pages->lines($scope['filters'], $scope['people'])->whereNotNull('cfdi_uuid')->whereNull('voided_at')->where('status', '!=', LineStatus::Rejected)
            ->orderByDesc('spent_on')->orderBy('id')->get();
        $isrCaps = ExpenseSetting::forCurrent()->isr_cap_warnings;
        // The caps of a day count every invoice of the request that day, whatever the filters keep.
        $daily = InvoiceWarnings::daily($isrCaps ? ExpenseLine::query()->whereIn('request_id', $lines->pluck('request_id')->unique()->values()->all())->whereNotNull('cfdi')->get() : [], $isrCaps);

        foreach ($lines as $line) {
            fwrite($out, DashboardCsv::line(self::row($line, $isrCaps, $daily[$line->id] ?? [])));
        }

        return $lines->count();
    }

    /**
     * @param  list<array{code: string, text: string}>  $daily
     * @return list<string>
     */
    private static function row(ExpenseLine $line, bool $isrCaps, array $daily): array
    {
        $invoice = $line->breakdown();
        $taxes = $invoice === null ? null : InvoiceTaxes::of($invoice);
        $money = fn (?int $cents): string => $taxes === null || $cents === null ? '' : Mxn::plain($cents);
        $notices = $invoice === null ? [] : [...InvoiceWarnings::of($invoice, $line->cfdi_total_cents ?? 0, $isrCaps, $line->paid_with), ...$daily];

        return [
            mb_strtoupper($line->cfdi_uuid ?? ''),
            $invoice->version ?? '',
            $invoice->issuedOn ?? '',
            $invoice->series ?? '',
            $invoice->folio ?? '',
            $line->issuer_rfc ?? '',
            $line->issuer_name ?? '',
            $invoice->issuerRegime ?? '',
            $invoice->use ?? '',
            $invoice->paymentForm ?? '',
            $invoice->paymentMethod ?? '',
            // Gastos takes only invoices in pesos (C-06).
            'MXN',
            $money($invoice?->subtotalCents),
            $money($invoice?->discountCents),
            $money($taxes?->iva16Base),
            $money($taxes?->iva16),
            $money($taxes?->iva8Base),
            $money($taxes?->iva8),
            $money($taxes?->iva0Base),
            $money($taxes?->exemptBase),
            $money($taxes?->nonObject),
            $money($taxes?->ieps),
            $money($invoice === null ? null : $invoice->transferredCents ?? 0),
            $money($taxes?->isrWithheld),
            $money($taxes?->ivaWithheld),
            $money($taxes?->iepsWithheld),
            $money($invoice === null ? null : $invoice->withheldCents ?? 0),
            $money($taxes?->lodging),
            $money($taxes?->otherLocal),
            $money($taxes?->localWithheld),
            $money($taxes?->tua),
            $money($taxes?->otherCharges),
            $money($taxes?->tip),
            implode('; ', $taxes->fuelPermits ?? []),
            $line->cfdi_total_cents === null ? '' : Mxn::plain($line->cfdi_total_cents),
            implode('; ', array_column($notices, 'text')),
            $taxes->otherDetail ?? '',
            $line->paid_with->forAccounting(),
            self::STATUS[$line->status->value] ?? '',
            $line->request_id,
        ];
    }
}
