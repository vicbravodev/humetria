<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Data\CfdiBreakdown;
use Illuminate\Support\Str;

/**
 * What accounting reads of the taxes of an invoice (investigación §5.a, derivados), in cents, as the invoice says them and
 * never recalculated from a rate: the summary first, which is already grouped and rounded (Anexo 20, p. 39); the concepts
 * only where the summary does not say it (a CFDI 3.3 has no base in its summary and leaves out what is exempt). The base of
 * a fee of IEPS is never money, so it is never a base here. The lodging tax is a local tax whose free name says so
 * (`hosped`, or `ISH` as a word, without accents nor capitals): it only groups, never decides.
 *
 * @phpstan-import-type Tax from CfdiBreakdown
 */
final readonly class InvoiceTaxes
{
    private const int RATE_16 = 160_000; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const int RATE_8 = 80_000; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * @param  list<array{label: string, base: int, amount: int|null}>  $ivaLines  the IVA transferred by rate, then exempt
     * @param  list<array{name: string, kind: 'transferred'|'withheld', amount: int, lodging: bool}>  $localLines
     * @param  list<string>  $fuelPermits  the permit of each concept of fuel that says one
     */
    private function __construct(
        public int $iva16Base,
        public int $iva16,
        public int $iva8Base,
        public int $iva8,
        public int $iva0Base,
        public int $exemptBase,
        public int $nonObject,
        public int $ieps,
        public int $isrWithheld,
        public int $ivaWithheld,
        public int $iepsWithheld,
        public int $lodging,
        public int $otherLocal,
        public int $localWithheld,
        public int $tua,
        public int $otherCharges,
        public int $tip,
        public array $ivaLines,
        public array $localLines,
        public array $fuelPermits,
        public string $otherDetail,
    ) {}

    public static function of(CfdiBreakdown $invoice): self
    {
        $only = fn (string $factor, ?int $rate): callable => fn (array $tax): bool => $tax['factor'] === $factor && ($rate === null || $tax['rate'] === $rate);
        $base = fn (string $factor, ?int $rate = null): ?int => self::federal($invoice->taxes, 'iva', 'transferred', $only($factor, $rate), 'base');
        $vat = fn (int $rate): ?int => self::federal($invoice->taxes, 'iva', 'transferred', $only('rate', $rate), 'amount');
        $all = fn (): bool => true;
        $locals = array_values(array_map(fn (array $tax): array => ['name' => $tax['name'] ?? '', 'kind' => $tax['kind'], 'amount' => Pesos::centsOf($tax['amount'] ?? 0), 'lodging' => $tax['kind'] === 'transferred' && self::isLodging($tax['name'])], array_filter($invoice->taxes, fn (array $tax): bool => $tax['scope'] === 'local')));
        $sum = fn (string $kind, ?bool $lodging = null): int => array_sum(array_map(fn (array $line): int => $line['amount'], array_filter($locals, fn (array $line): bool => $line['kind'] === $kind && ($lodging === null || $line['lodging'] === $lodging))));
        $lines = array_values(array_filter([
            ...array_map(fn (int $rate): ?array => self::ivaLine('IVA '.self::rateText($rate * 100).' %', $base('rate', $rate), $vat($rate)), [self::RATE_16, self::RATE_8, 0]),
            self::ivaLine('IVA exento', $base('exempt'), null),
        ]));

        return new self(
            $base('rate', self::RATE_16) ?? 0,
            $vat(self::RATE_16) ?? 0,
            $base('rate', self::RATE_8) ?? 0,
            $vat(self::RATE_8) ?? 0,
            $base('rate', 0) ?? 0,
            $base('exempt') ?? 0,
            self::conceptsCents($invoice, fn (array $concept, int $index): bool => ! array_any($invoice->taxes, fn (array $tax): bool => $tax['scope'] === 'concept' && $tax['concept'] === $index)),
            self::federal($invoice->taxes, 'ieps', 'transferred', $all, 'amount') ?? 0,
            self::federal($invoice->taxes, 'isr', 'withheld', $all, 'amount') ?? 0,
            self::federal($invoice->taxes, 'iva', 'withheld', $all, 'amount') ?? 0,
            self::federal($invoice->taxes, 'ieps', 'withheld', $all, 'amount') ?? 0,
            $sum('transferred', true),
            $sum('transferred', false),
            $sum('withheld'),
            Pesos::centsOf($invoice->tuaMicros ?? 0),
            Pesos::centsOf($invoice->otherChargesMicros ?? 0),
            self::conceptsCents($invoice, fn (array $concept): bool => $concept['taxObject'] === '01' && str_contains(Str::lower(Str::ascii($concept['description'])), 'propina')),
            $lines,
            $locals,
            array_values(array_unique(array_filter(array_map(fn (array $concept): ?string => in_array($concept['key'], TaxLaw::FUEL_KEYS, true) ? $concept['identification'] : null, $invoice->concepts)))),
            self::otherDetail($invoice->taxes),
        );
    }

    /** A local tax whose name says it is the lodging tax (investigación §2.2). */
    public static function isLodging(?string $name): bool
    {
        return $name !== null && preg_match('/hosped|\bish\b/', Str::lower(Str::ascii($name))) === 1;
    }

    /** A rate or fee in millionths as people read it: 160000 is «16», 106666 is «10.6666», 5657900 is «5.6579». */
    public static function rateText(int $millionths): string
    {
        return rtrim(rtrim(sprintf('%d.%06d', intdiv($millionths, 1_000_000), $millionths % 1_000_000), '0'), '.');
    }

    /**
     * The `$field` of the federal lines of a tax, kind and factor that `$which` keeps, in cents: from the summary where it
     * says it, else from the concepts; null when neither says it.
     *
     * @param  list<Tax>  $taxes
     * @param  'iva'|'ieps'|'isr'  $tax
     * @param  'transferred'|'withheld'  $kind
     * @param  callable(Tax): bool  $which
     * @param  'base'|'amount'  $field
     */
    private static function federal(array $taxes, string $tax, string $kind, callable $which, string $field): ?int
    {
        // The base of a fee (litres, cigarettes) is never money.
        $kept = array_filter($taxes, fn (array $line): bool => $line['tax'] === $tax && $line['kind'] === $kind && ($field === 'amount' || $line['factor'] !== 'fee') && $which($line));

        foreach (['summary', 'concept'] as $scope) {
            $values = array_filter(array_map(fn (array $line): ?int => $line[$field], array_filter($kept, fn (array $line): bool => $line['scope'] === $scope)), is_int(...));

            if ($values !== []) {
                // The summary is already rounded to the cent; the concepts add up in millionths and are rounded once.
                return Pesos::centsOf(array_sum($values));
            }
        }

        return null;
    }

    /** @return array{label: string, base: int, amount: int|null}|null */
    private static function ivaLine(string $label, ?int $base, ?int $amount): ?array
    {
        return $base === null && $amount === null ? null : ['label' => $label, 'base' => $base ?? 0, 'amount' => $amount];
    }

    /** @param  callable(array{key: string, description: string, quantity: int|null, unit: string|null, unitValue: int|null, amount: int, discount: int|null, taxObject: string|null, identification: string|null}, int): bool  $which */
    private static function conceptsCents(CfdiBreakdown $invoice, callable $which): int
    {
        $amounts = [];

        foreach ($invoice->concepts as $index => $concept) {
            if ($which($concept, $index)) {
                $amounts[] = $concept['amount'];
            }
        }

        return Pesos::centsOf(array_sum($amounts));
    }

    /**
     * What a fixed column cannot say: IEPS of the summary by its factor and rate or fee, and IVA at a rate that is none
     * of 16, 8 or 0 %, as «IEPS cuota 5.6579: 226.32».
     *
     * @param  list<Tax>  $taxes
     */
    private static function otherDetail(array $taxes): string
    {
        $odd = array_filter($taxes, fn (array $tax): bool => $tax['scope'] === 'summary' && $tax['kind'] === 'transferred' && $tax['factor'] !== 'exempt'
            && ($tax['tax'] === 'ieps' || ! in_array($tax['rate'], [self::RATE_16, self::RATE_8, 0], true)));

        return implode('; ', array_map(fn (array $tax): string => sprintf('%s %s %s: %s', strtoupper($tax['tax']), $tax['factor'] === 'fee' ? 'cuota' : 'tasa', self::rateText($tax['rate'] ?? 0), number_format(Pesos::centsOf($tax['amount'] ?? 0) / 100, 2, '.', '')), $odd));
    }
}
