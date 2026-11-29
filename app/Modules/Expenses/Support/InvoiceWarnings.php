<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Data\CfdiBreakdown;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Support\Mxn;
use Illuminate\Support\Str;

/**
 * The notices to accounting of an invoice (investigación §5.b; criterios C-24 and C-25): each a short sentence of its own,
 * in the order of their codes, read off what the invoice says and never blocking nor changing anything. Those of the caps
 * of the LISR (a meal in a restaurant, and the food or the car of a day of a request above its daily cap) only while the
 * company keeps them on; and paid with the company card, an invoice whose form of payment is not a card's (C-27). The régimen and postal code of the receiver (A14) are not compared: Humetría does not know the
 * company's; its RFC is, and an invoice to another is refused (C-07).
 *
 * @phpstan-type Notice array{code: string, text: string}
 */
final class InvoiceWarnings
{
    /** @return list<Notice> */
    public static function of(CfdiBreakdown $invoice, int $totalCents, bool $isrCaps, PaidWith $paidWith = PaidWith::Own): array
    {
        $taxes = InvoiceTaxes::of($invoice);
        $cash = $invoice->paymentForm === '01';
        $fuel = array_values(array_filter($invoice->concepts, fn (array $concept): bool => in_array($concept['key'], TaxLaw::FUEL_KEYS, true)));
        $vat = array_any($invoice->taxes, fn (array $tax): bool => $tax['tax'] === 'iva' && $tax['kind'] === 'transferred' && ($tax['amount'] ?? 0) > 0);
        $untaxed = array_any(array_keys($invoice->concepts), fn (int $index): bool => $invoice->concepts[$index]['taxObject'] !== null && $invoice->concepts[$index]['taxObject'] !== '02'
            || ! array_any($invoice->taxes, fn (array $tax): bool => $tax['scope'] === 'concept' && $tax['concept'] === $index));
        $sums = ($invoice->subtotalCents ?? 0) - ($invoice->discountCents ?? 0) + ($invoice->transferredCents ?? 0) - ($invoice->withheldCents ?? 0)
            + ($invoice->localTransferredCents ?? 0) - ($invoice->localWithheldCents ?? 0);
        $border = $taxes->iva8 > 0 || $taxes->iva8Base > 0;

        $texts = array_filter([
            'A1' => $cash && $totalCents > TaxLaw::CASH_LIMIT_CENTS ? 'Pagada en efectivo por más de '.Mxn::text(TaxLaw::CASH_LIMIT_CENTS).': no sería deducible.' : null,
            'A2' => $cash && $fuel !== [] ? 'Combustible pagado en efectivo: no sería deducible a ningún monto.' : null,
            'A3' => array_any($fuel, fn (array $concept): bool => ! str_starts_with($concept['identification'] ?? '', TaxLaw::FUEL_PERMIT_PREFIX)) ? 'Combustible sin número de permiso en la factura.' : null,
            'A4' => $invoice->paymentMethod === 'PPD' || $invoice->paymentForm === '99' ? 'Pago en parcialidades o diferido (PPD): el IVA se acredita con el comprobante de pago.' : null,
            'A5' => match ($invoice->use) {
                null, TaxLaw::GENERAL_USE => null,
                TaxLaw::NO_TAX_EFFECT_USE => 'Factura sin efectos fiscales (uso S01).',
                default => "Uso del CFDI {$invoice->use}, no G03 (gastos en general).",
            },
            'A6' => ($invoice->withheldCents ?? 0) > 0 || ($invoice->localWithheldCents ?? 0) > 0 ? 'Trae retenciones: la empresa debe enterarlas, y se paga el total, no el subtotal más el IVA.' : null,
            'A7' => $invoice->issuerRegime === TaxLaw::RESICO && $taxes->isrWithheld === 0 ? 'Emisor en RESICO: una persona moral debía retenerle el 1.25 % de ISR.' : null,
            'A8' => ! $vat && $untaxed ? 'Sin IVA desglosado: esta factura no deja IVA acreditable.' : null,
            'A9' => $border ? ($invoice->issuedOn > TaxLaw::BORDER_VAT_UNTIL ? 'IVA de 8 % (región fronteriza), con fecha posterior al fin del estímulo (31-12-2026).' : 'IVA de 8 % (región fronteriza).') : null,
            'A10' => self::keyed($invoice, TaxLaw::LODGING_PREFIXES) && $taxes->lodging === 0 ? 'Hospedaje sin impuesto sobre hospedaje en la factura.' : null,
            'A11' => $isrCaps && self::keyed($invoice, [TaxLaw::RESTAURANT_PREFIX]) ? 'Consumo en restaurante: fuera de viáticos solo se deduce el 8.5 %, y pagado con tarjeta.' : null,
            'A12' => $taxes->tip > 0 ? 'Propina incluida en la factura: no causa IVA.' : null,
            'A13' => $invoice->version === '3.3' ? 'Factura en versión 3.3: la vigente es la 4.0.' : null,
            'A15' => $invoice->subtotalCents !== null && abs($sums - $totalCents) > 1 ? 'Las sumas de la factura no cuadran con su total.' : null,
            'A16' => $invoice->tuaMicros !== null ? 'Boleto con TUA y cargos de aerolínea (informativo).' : null,
            'TARJETA' => $paidWith === PaidWith::CompanyCard && ! in_array($invoice->paymentForm, TaxLaw::CARD_PAYMENT_FORMS, true)
                ? 'Pagado con la tarjeta de la empresa, pero la factura '.($invoice->paymentForm === null ? 'no dice su forma de pago' : 'dice forma de pago '.SatCatalogs::paymentForm($invoice->paymentForm))
                    .': se esperaba 04 (tarjeta de crédito) o 28 (tarjeta de débito).'
                : null,
        ], is_string(...));

        return array_map(fn (string $text, string $code): array => ['code' => $code, 'text' => $text], array_values($texts), array_keys($texts));
    }

    /**
     * Whether a concept of the invoice has a key of one of these prefixes.
     *
     * @param  list<string>  $prefixes
     */
    private static function keyed(CfdiBreakdown $invoice, array $prefixes): bool
    {
        return array_any($invoice->concepts, fn (array $concept): bool => array_any($prefixes, fn (string $prefix): bool => str_starts_with($concept['key'], $prefix)));
    }

    /**
     * The food and the car of each day of a request above the daily caps of the LISR, art. 28, fr. V, before IVA (what is
     * deducted): every invoice of the request still claimed (neither rejected nor voided) that day adds what its concepts
     * of food or car hire are, less their discount, a tip aside. Each line that adds to a day past its cap carries the
     * notice. Nothing while the company has them off.
     *
     * @param  iterable<ExpenseLine>  $lines
     * @return array<string, list<Notice>> by line
     */
    public static function daily(iterable $lines, bool $isrCaps): array
    {
        $days = [];

        foreach ($isrCaps ? $lines : [] as $line) {
            $invoice = $line->breakdown();

            if ($invoice === null || $line->spent_on === null || $line->voided_at !== null || $line->status === LineStatus::Rejected) {
                continue;
            }

            foreach (['ISR-ALIM' => TaxLaw::FOOD_PREFIX, 'ISR-AUTO' => TaxLaw::CAR_RENTAL_PREFIX] as $code => $prefix) {
                $millionths = self::spentOn($invoice, $prefix);

                if ($millionths > 0) {
                    $day = "{$line->request_id}|{$line->spent_on->toDateString()}";
                    $days[$code][$day]['total'] = ($days[$code][$day]['total'] ?? 0) + $millionths;
                    $days[$code][$day]['lines'][] = $line->id;
                }
            }
        }

        $notices = [];

        foreach ($days as $code => $byDay) {
            [$cap, $what, $who] = $code === 'ISR-ALIM' ? [TaxLaw::FOOD_DAILY_CENTS, 'Alimentos', ' por persona'] : [TaxLaw::CAR_RENTAL_DAILY_CENTS, 'Renta de auto', ''];

            foreach ($byDay as $day) {
                if ($day['total'] > $cap * 10_000) {
                    foreach ($day['lines'] as $id) {
                        $notices[$id][] = ['code' => $code, 'text' => "{$what} de ese día por ".Mxn::text(Pesos::centsOf($day['total'])).': la ley del ISR deduce hasta '.Mxn::text($cap)." diarios{$who}."];
                    }
                }
            }
        }

        return $notices;
    }

    /** What the concepts of a key prefix add up, less their discount and without a tip, in millionths. */
    private static function spentOn(CfdiBreakdown $invoice, string $prefix): int
    {
        return array_sum(array_map(fn (array $concept): int => str_starts_with($concept['key'], $prefix) && ! str_contains(Str::lower(Str::ascii($concept['description'])), 'propina')
            ? max(0, $concept['amount'] - ($concept['discount'] ?? 0)) : 0, $invoice->concepts));
    }
}
