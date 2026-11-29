<?php

declare(strict_types=1);

use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\InvoiceWarnings;
use App\Modules\Expenses\Support\TaxLaw;
use Tests\TestCase;

uses(TestCase::class);

mutates(InvoiceWarnings::class);
mutates(TaxLaw::class);

// The notices to accounting of investigación §5.b and the caps of the LISR (decisión 1 de Victor): they inform and never
// block. Each says what it is in a short sentence of its own.

/** @param  array<string, string>  $replace */
function noticeFacts(string $fixture, array $replace = []): CfdiFacts
{
    return CfdiReader::read(strtr((string) file_get_contents(dirname(__DIR__, 2)."/Fixtures/expenses/{$fixture}.xml"), $replace));
}

/**
 * The codes of the notices of an invoice.
 *
 * @param  array<string, string>  $replace
 * @return list<string>
 */
function noticeCodes(string $fixture, array $replace = [], bool $isrCaps = true): array
{
    $facts = noticeFacts($fixture, $replace);

    return array_column(InvoiceWarnings::of($facts->breakdown ?? throw new LogicException('no breakdown'), $facts->totalCents, $isrCaps), 'code');
}

it('says nothing of an invoice with nothing to say (the flight with its TUA aside)', function (): void {
    expect(noticeCodes('cfdi40-flight'))->toBe(['A16'])
        ->and(noticeCodes('cfdi40-fuel'))->toBe([]);
});

it('warns of cash above $2,000.00, never at it', function (string $total, array $codes): void {
    expect(noticeCodes('cfdi40-exempt', ['SubTotal="30.00"' => "SubTotal=\"{$total}\"", 'Base="30.00"' => "Base=\"{$total}\"", 'Total="30.00"' => "Total=\"{$total}\""]))->toBe($codes);
})->with([['2000.00', []], ['2000.01', ['A1']]]);

it('warns of fuel paid in cash at any amount, and of fuel without the permit of its station', function (): void {
    expect(noticeCodes('cfdi40-fuel', ['FormaPago="28"' => 'FormaPago="01"']))->toBe(['A2'])
        ->and(noticeCodes('cfdi40-fuel', [' NoIdentificacion="PL/00000/EXP/ES/2015-000123"' => '']))->toBe(['A3'])
        ->and(noticeCodes('cfdi40-fuel', ['NoIdentificacion="PL/' => 'NoIdentificacion="XX/']))->toBe(['A3']);
});

it('warns of an invoice paid later or in parts', function (string $replace): void {
    expect(noticeCodes('cfdi40-fuel', [$replace => str_contains($replace, 'Metodo') ? 'MetodoPago="PPD"' : 'FormaPago="99"']))->toBe(['A4']);
})->with(['MetodoPago="PUE"', 'FormaPago="28"']);

it('warns of a use other than G03, and says when the invoice has no tax effects', function (): void {
    $notices = fn (string $use): array => InvoiceWarnings::of(noticeFacts('cfdi40-fuel', ['UsoCFDI="G03"' => "UsoCFDI=\"{$use}\""])->breakdown ?? throw new LogicException, 1000_00, true);

    expect($notices('G01'))->toBe([['code' => 'A5', 'text' => 'Uso del CFDI G01, no G03 (gastos en general).']])
        ->and($notices('S01'))->toBe([['code' => 'A5', 'text' => 'Factura sin efectos fiscales (uso S01).']]);
});

it('warns of the retentions of the fees, and of a RESICO issuer without the retention of its ISR', function (): void {
    expect(noticeCodes('cfdi40-fees'))->toBe(['A6'])
        ->and(noticeCodes('cfdi40-fuel', ['RegimenFiscal="601"' => 'RegimenFiscal="626"']))->toBe(['A7'])
        ->and(noticeCodes('cfdi40-fees', ['RegimenFiscal="612"' => 'RegimenFiscal="626"']))->toBe(['A6']);
});

it('warns when no IVA is broken down and a concept has none, never of what is exempt', function (): void {
    expect(noticeCodes('cfdi40-restaurant-tip', ['Importe="200.000000"' => 'Importe="0.000000"', 'Importe="200.00"' => 'Importe="0.00"', 'TasaOCuota="0.160000"' => 'TasaOCuota="0.000000"']))->toContain('A8')
        ->and(noticeCodes('cfdi40-exempt'))->toBe([]);
});

it('warns of the IVA of 8 % at the border, and of its date past the decree', function (): void {
    $notices = fn (string $date): array => array_column(InvoiceWarnings::of(noticeFacts('cfdi40-border', ['Fecha="2026-11-14' => "Fecha=\"{$date}"])->breakdown ?? throw new LogicException, 1022_00, false), 'text');

    expect($notices('2026-12-31'))->toBe(['IVA de 8 % (región fronteriza).'])
        ->and($notices('2027-01-01'))->toBe(['IVA de 8 % (región fronteriza), con fecha posterior al fin del estímulo (31-12-2026).']);
});

it('warns of lodging without its lodging tax, of a meal in a restaurant only with the caps of the LISR on, of a tip and of a 3.3', function (): void {
    expect(noticeCodes('cfdi40-hotel'))->toBe(['A11'])
        ->and(noticeCodes('cfdi40-hotel', isrCaps: false))->toBe([])
        ->and(noticeCodes('cfdi40-hotel', ['ImpLocTrasladado="ISH"' => 'ImpLocTrasladado="Cedular"'], false))->toBe(['A10'])
        ->and(noticeCodes('cfdi40-restaurant-tip', isrCaps: false))->toBe(['A12'])
        ->and(noticeCodes('cfdi33-mixed'))->toBe(['A13']);
});

it('warns when the sums of the invoice do not add up to its total, past a cent', function (string $total, array $codes): void {
    expect(noticeCodes('cfdi40-fees', ['Total="2860.00"' => "Total=\"{$total}\""]))->toBe($codes);
})->with([['2860.01', ['A6']], ['2860.02', ['A6', 'A15']], ['2859.98', ['A6', 'A15']]]);

it('says every notice in a short sentence of its own, without a semicolon, for the CSV', function (): void {
    $texts = array_column([
        ...InvoiceWarnings::of(noticeFacts('cfdi40-fees', ['Total="2860.00"' => 'Total="1.00"', 'RegimenFiscal="612"' => 'RegimenFiscal="626"'])->breakdown ?? throw new LogicException, 1_00, true),
        ...InvoiceWarnings::of(noticeFacts('cfdi40-fuel', ['FormaPago="28"' => 'FormaPago="01"', 'MetodoPago="PUE"' => 'MetodoPago="PPD"', ' NoIdentificacion="PL/00000/EXP/ES/2015-000123"' => ''])->breakdown ?? throw new LogicException, 2500_00, true),
    ], 'text');

    expect($texts)->toBe([
        'Trae retenciones: la empresa debe enterarlas, y se paga el total, no el subtotal más el IVA.',
        'Las sumas de la factura no cuadran con su total.',
        'Pagada en efectivo por más de $2,000.00: no sería deducible.',
        'Combustible pagado en efectivo: no sería deducible a ningún monto.',
        'Combustible sin número de permiso en la factura.',
        'Pago en parcialidades o diferido (PPD): el IVA se acredita con el comprobante de pago.',
        'Las sumas de la factura no cuadran con su total.',
    ])->and(implode('', $texts))->not->toContain(';');
});

/** A line of a request with the invoice of a fixture, spent on a day. */
function cappedLine(string $id, string $request, string $fixture, string $day, array $replace = [], LineStatus $status = LineStatus::Pending): ExpenseLine
{
    return (new ExpenseLine)->forceFill(['id' => $id, 'request_id' => $request, 'spent_on' => $day, 'status' => $status, 'cfdi_uuid' => $id, 'cfdi' => noticeFacts($fixture, $replace)->breakdown?->toArray()]);
}

it('warns of the food of a day of one request above $750.00 before IVA, never at it, on each line of that day that has food', function (): void {
    // The restaurant: $1,250.00 of food. Down to $750.00 exactly, and one cent more.
    $food = fn (string $amount): array => ['Importe="1250.00"' => "Importe=\"{$amount}\"", 'ValorUnitario="1250.00"' => "ValorUnitario=\"{$amount}\""];
    $daily = fn (ExpenseLine ...$lines): array => array_map(fn (array $notices): array => array_column($notices, 'text'), InvoiceWarnings::daily($lines, true));

    expect($daily(cappedLine('a', 'r', 'cfdi40-restaurant-tip', '2026-11-11', $food('750.00'))))->toBe([])
        ->and($daily(cappedLine('a', 'r', 'cfdi40-restaurant-tip', '2026-11-11', $food('750.01'))))->toBe(['a' => ['Alimentos de ese día por $750.01: la ley del ISR deduce hasta $750.00 diarios por persona.']])
        // Two meals of the same day add up; the breakfast of the hotel too, but not its room nor the fuel.
        ->and(array_keys($daily(cappedLine('a', 'r', 'cfdi40-restaurant-tip', '2026-11-11', $food('600.00')), cappedLine('b', 'r', 'cfdi40-hotel', '2026-11-11'), cappedLine('c', 'r', 'cfdi40-fuel', '2026-11-11'))))->toBe(['a', 'b'])
        // Another day, another request, a rejected line or a voided one do not.
        ->and($daily(cappedLine('a', 'r', 'cfdi40-restaurant-tip', '2026-11-11', $food('600.00')), cappedLine('b', 'r', 'cfdi40-hotel', '2026-11-12'), cappedLine('c', 's', 'cfdi40-hotel', '2026-11-11'), cappedLine('d', 'r', 'cfdi40-hotel', '2026-11-11', status: LineStatus::Rejected)))->toBe([])
        ->and(InvoiceWarnings::daily([cappedLine('a', 'r', 'cfdi40-restaurant-tip', '2026-11-11', $food('900.00'))], false))->toBe([]);
});

it('warns of the car rented in a day above $850.00 before IVA, never at it', function (): void {
    $car = fn (string $amount): array => ['ClaveProdServ="15101515"' => 'ClaveProdServ="78111808"', 'Importe="862.068960"' => "Importe=\"{$amount}\""];

    expect(InvoiceWarnings::daily([cappedLine('a', 'r', 'cfdi40-fuel', '2026-11-12', $car('850.00'))], true))->toBe([])
        ->and(InvoiceWarnings::daily([cappedLine('a', 'r', 'cfdi40-fuel', '2026-11-12', $car('850.000001'))], true))->toBe(['a' => [['code' => 'ISR-AUTO', 'text' => 'Renta de auto de ese día por $850.00: la ley del ISR deduce hasta $850.00 diarios.']]]);
});

// Paid with the company card, its invoice says so with the form of a card, 04 or 28 (C-27, c_FormaPago); when it does not,
// accounting is told, never refused.
it('tells when what the company card paid has an invoice of another form of payment, or of none', function (array $replace, PaidWith $paidWith, ?string $notice): void {
    $facts = noticeFacts('cfdi40-hotel', $replace);
    $notices = array_column(InvoiceWarnings::of($facts->breakdown ?? throw new LogicException('no breakdown'), $facts->totalCents, false, $paidWith), 'text', 'code');

    expect($notices['TARJETA'] ?? null)->toBe($notice);
})->with([
    'the card, by credit card' => [[], PaidWith::CompanyCard, null],
    'the card, by debit card' => [['FormaPago="04"' => 'FormaPago="28"'], PaidWith::CompanyCard, null],
    'the card, by transfer' => [['FormaPago="04"' => 'FormaPago="03"'], PaidWith::CompanyCard, 'Pagado con la tarjeta de la empresa, pero la factura dice forma de pago 03 · Transferencia electrónica: se esperaba 04 (tarjeta de crédito) o 28 (tarjeta de débito).'],
    'the card, without a form of payment' => [['FormaPago="04" ' => ''], PaidWith::CompanyCard, 'Pagado con la tarjeta de la empresa, pero la factura no dice su forma de pago: se esperaba 04 (tarjeta de crédito) o 28 (tarjeta de débito).'],
    'the person\'s money, by transfer' => [['FormaPago="04"' => 'FormaPago="03"'], PaidWith::Own, null],
    'the wallet, by transfer' => [['FormaPago="04"' => 'FormaPago="03"'], PaidWith::CompanyWallet, null],
]);

it('says nothing of the card of a line paid by the person unless told how it was paid', function (): void {
    $facts = noticeFacts('cfdi40-hotel', ['FormaPago="04"' => 'FormaPago="03"']);

    expect(array_column(InvoiceWarnings::of($facts->breakdown ?? throw new LogicException('no breakdown'), $facts->totalCents, false), 'code'))->not->toContain('TARJETA');
});

it('takes each key of fuel of the SAT for fuel paid in cash', function (string $key): void {
    expect(noticeCodes('cfdi40-fuel', ['ClaveProdServ="15101515"' => "ClaveProdServ=\"{$key}\"", 'FormaPago="28"' => 'FormaPago="01"']))->toBe(['A2']);
})->with(['15101514', '15101515', '15101505']);

it('takes each kind of lodging of the SAT, hotels and hotel rooms, for lodging without its lodging tax', function (string $key): void {
    expect(noticeCodes('cfdi40-hotel', ['ClaveProdServ="90111800"' => "ClaveProdServ=\"{$key}\"", 'ImpLocTrasladado="ISH"' => 'ImpLocTrasladado="Cedular"'], false))->toBe(['A10']);
})->with(['90111500', '90111800']);
