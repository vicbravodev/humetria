<?php

declare(strict_types=1);

use App\Modules\Expenses\Data\CfdiBreakdown;
use App\Modules\Expenses\Support\CfdiDetailReader;
use App\Modules\Expenses\Support\CfdiReader;
use Tests\TestCase;

uses(TestCase::class);

mutates(CfdiDetailReader::class, CfdiReader::class);

// Everything a CFDI says of its taxes and of what helps accounting (investigación §5.a), read as whole numbers: amounts of
// the invoice in cents, of a concept and of each line of taxes in millionths of a peso, rates and fees in millionths.

/** @param  (Closure(string): string)|null  $change */
function cfdiDetail(string $name, ?Closure $change = null): CfdiBreakdown
{
    $xml = (string) file_get_contents(dirname(__DIR__, 2)."/Fixtures/expenses/{$name}.xml");
    $breakdown = CfdiReader::read($change === null ? $xml : $change($xml))->breakdown;

    expect($breakdown)->not->toBeNull();

    return $breakdown ?? throw new LogicException('read without its breakdown');
}

/**
 * @param  array<string, mixed>  $only
 * @return array<string, mixed>
 */
function taxRow(array $only): array
{
    return ['scope' => 'summary', 'concept' => null, 'kind' => 'transferred', 'tax' => 'iva', 'factor' => 'rate', 'rate' => 160_000, 'base' => null, 'amount' => null, 'name' => null, ...$only];
}

it('reads the head of a CFDI 4.0: version, series, folio, subtotal, payment, use, regimes, postal codes, export and stamp', function (): void {
    $hotel = cfdiDetail('cfdi40-hotel');

    expect($hotel->version)->toBe('4.0')
        ->and($hotel->issuedOn)->toBe('2026-11-10')
        ->and($hotel->series)->toBe('HC')
        ->and($hotel->folio)->toBe('5521')
        ->and($hotel->subtotalCents)->toBe(3820_00)
        ->and($hotel->discountCents)->toBeNull()
        ->and($hotel->paymentForm)->toBe('04')
        ->and($hotel->paymentMethod)->toBe('PUE')
        ->and($hotel->use)->toBe('G03')
        ->and($hotel->receiverRegime)->toBe('601')
        ->and($hotel->receiverPostalCode)->toBe('06600')
        ->and($hotel->issuerRegime)->toBe('601')
        ->and($hotel->export)->toBe('01')
        ->and($hotel->placeOfIssue)->toBe('06000')
        ->and($hotel->stampedAt)->toBe('2026-11-10T12:00:05')
        ->and($hotel->transferredCents)->toBe(611_20)
        ->and($hotel->withheldCents)->toBeNull();
});

it('reads the federal taxes of the summary and of each concept, and the local ones with their name and rate as written (hotel)', function (): void {
    $hotel = cfdiDetail('cfdi40-hotel');

    expect($hotel->taxes)->toBe([
        taxRow(['base' => 3820_000_000, 'amount' => 611_200_000]),
        taxRow(['scope' => 'concept', 'concept' => 0, 'base' => 3600_000_000, 'amount' => 576_000_000]),
        taxRow(['scope' => 'concept', 'concept' => 1, 'base' => 220_000_000, 'amount' => 35_200_000]),
        taxRow(['scope' => 'local', 'tax' => 'local', 'factor' => null, 'rate' => 3_500_000, 'amount' => 126_000_000, 'name' => 'ISH']),
    ])
        ->and($hotel->localTransferredCents)->toBe(126_00)
        ->and($hotel->localWithheldCents)->toBe(0);
});

it('reads a local rate however the issuer writes it, and keeps its amount', function (): void {
    $hotel = cfdiDetail('cfdi40-hotel', fn (string $xml): string => str_replace('TasadeTraslado="3.50"', 'TasadeTraslado="0.03"', $xml));

    expect($hotel->taxes[3])->toBe(taxRow(['scope' => 'local', 'tax' => 'local', 'factor' => null, 'rate' => 30_000, 'amount' => 126_000_000, 'name' => 'ISH']));
});

it('reads every concept: key, description, quantity, unit, unit value, amount, discount, object of tax and identification', function (): void {
    expect(cfdiDetail('cfdi40-fuel')->concepts)->toBe([[
        'key' => '15101515', 'description' => 'Gasolina premium', 'quantity' => 40_000_000, 'unit' => 'LTR', 'unitValue' => 21_551_724,
        'amount' => 862_068_960, 'discount' => null, 'taxObject' => '02', 'identification' => 'PL/00000/EXP/ES/2015-000123',
    ]])
        ->and(cfdiDetail('cfdi40-border')->concepts[0]['discount'])->toBe(100_000_000)
        ->and(cfdiDetail('cfdi40-border')->discountCents)->toBe(100_00);
});

it('reads the retentions of the summary, which say no rate, and of the concept, which do (fees)', function (): void {
    $fees = cfdiDetail('cfdi40-fees');

    expect($fees->withheldCents)->toBe(620_00)
        ->and($fees->issuerRegime)->toBe('612')
        ->and($fees->paymentForm)->toBe('03')
        ->and(array_values(array_filter($fees->taxes, fn (array $tax): bool => $tax['kind'] === 'withheld')))->toBe([
            taxRow(['kind' => 'withheld', 'tax' => 'isr', 'factor' => null, 'rate' => null, 'amount' => 300_000_000]),
            taxRow(['kind' => 'withheld', 'tax' => 'iva', 'factor' => null, 'rate' => null, 'amount' => 320_000_000]),
            taxRow(['scope' => 'concept', 'concept' => 0, 'kind' => 'withheld', 'tax' => 'isr', 'rate' => 100_000, 'base' => 3000_000_000, 'amount' => 300_000_000]),
            taxRow(['scope' => 'concept', 'concept' => 0, 'kind' => 'withheld', 'tax' => 'iva', 'rate' => 106_666, 'base' => 3000_000_000, 'amount' => 319_998_000]),
        ]);
});

it('reads every rate of the summary, not only the first (8 % and 0 % at the border)', function (): void {
    $summary = array_values(array_filter(cfdiDetail('cfdi40-border')->taxes, fn (array $tax): bool => $tax['scope'] === 'summary'));

    expect($summary)->toBe([
        taxRow(['rate' => 80_000, 'base' => 900_000_000, 'amount' => 72_000_000]),
        taxRow(['rate' => 0, 'base' => 50_000_000, 'amount' => 0]),
    ]);
});

it('reads an exempt line with its base and nothing else', function (): void {
    expect(cfdiDetail('cfdi40-exempt')->taxes)->toBe([
        taxRow(['factor' => 'exempt', 'rate' => null, 'base' => 30_000_000]),
        taxRow(['scope' => 'concept', 'concept' => 0, 'factor' => 'exempt', 'rate' => null, 'base' => 30_000_000]),
    ])->and(cfdiDetail('cfdi40-exempt')->transferredCents)->toBeNull();
});

it('reads a CFDI 3.3: no object of tax, no base in the summary, an exempt concept and one without taxes', function (): void {
    $old = cfdiDetail('cfdi33-mixed');

    expect($old->version)->toBe('3.3')
        ->and($old->receiverRegime)->toBeNull()
        ->and($old->receiverPostalCode)->toBeNull()
        ->and($old->export)->toBeNull()
        ->and($old->concepts[2]['taxObject'])->toBeNull()
        ->and($old->taxes)->toBe([
            taxRow(['amount' => 16_000_000]),
            taxRow(['scope' => 'concept', 'concept' => 0, 'base' => 100_000_000, 'amount' => 16_000_000]),
            taxRow(['scope' => 'concept', 'concept' => 1, 'factor' => 'exempt', 'rate' => null, 'base' => 50_000_000]),
        ]);
});

it('reads the airline complement: the TUA and the other charges with their code, which never add to the total', function (): void {
    $flight = cfdiDetail('cfdi40-flight');

    expect($flight->tuaMicros)->toBe(520_000_000)
        ->and($flight->otherChargesMicros)->toBe(150_000_000)
        ->and($flight->charges)->toBe([['code' => 'YQ', 'amount' => 150_000_000]])
        ->and(cfdiDetail('cfdi40-hotel')->tuaMicros)->toBeNull()
        ->and(cfdiDetail('cfdi40-hotel')->charges)->toBe([]);
});

it('reads a concept without taxes and an invoice without the node of taxes', function (): void {
    $tip = cfdiDetail('cfdi40-restaurant-tip');
    $bare = cfdiDetail('cfdi40-restaurant-tip', fn (string $xml): string => preg_replace('#<cfdi:Impuestos TotalImpuestosTrasladados="200.00">.*?</cfdi:Impuestos>\s*<cfdi:Complemento>#s', '<cfdi:Complemento>', $xml) ?? '');

    expect($tip->concepts[1])->toMatchArray(['description' => 'Propina', 'taxObject' => '01', 'amount' => 150_000_000])
        ->and(array_filter($tip->taxes, fn (array $tax): bool => $tax['concept'] === 1))->toBe([])
        ->and(array_filter($bare->taxes, fn (array $tax): bool => $tax['scope'] === 'summary'))->toBe([])
        ->and($bare->transferredCents)->toBeNull();
});

it('reads a fee of IEPS with its fee in millionths, up to 72.1605', function (): void {
    $fuel = cfdiDetail('cfdi40-fuel', fn (string $xml): string => str_replace('<cfdi:Traslado Base="862.07"', '<cfdi:Traslado Base="40.000000" Impuesto="003" TipoFactor="Cuota" TasaOCuota="72.160500" Importe="226.32"/><cfdi:Traslado Base="862.07"', $xml));

    expect($fuel->taxes[0])->toBe(taxRow(['tax' => 'ieps', 'factor' => 'fee', 'rate' => 72_160_500, 'base' => 40_000_000, 'amount' => 226_320_000]));
});

it('rounds an amount of the invoice given with six decimals to the cent, half up', function (string $written, int $cents): void {
    $hotel = cfdiDetail('cfdi40-hotel', fn (string $xml): string => str_replace('SubTotal="3820.00"', "SubTotal=\"{$written}\"", $xml));

    expect($hotel->subtotalCents)->toBe($cents);
})->with([['3820.004999', 3820_00], ['3820.005', 3820_01], ['3820', 3820_00], ['0.000001', 0]]);

it('ignores what it cannot read without refusing the invoice: an unknown tax or factor, an amount that is not one, a code too long', function (): void {
    $odd = cfdiDetail('cfdi40-hotel', fn (string $xml): string => str_replace(
        ['<cfdi:Traslado Base="3820.00" Impuesto="002"', 'Base="220.000000" Impuesto="002" TipoFactor="Tasa"', 'Base="3600.000000"', 'FormaPago="04"', 'SubTotal="3820.00"', 'Serie="HC"', 'Importe="126.00"/>'],
        ['<cfdi:Traslado Base="1.00" Impuesto="004" TipoFactor="Tasa" TasaOCuota="0.1" Importe="1.00"/><cfdi:Traslado Base="3820.00" Impuesto="002"', 'Base="220.000000" Impuesto="002" TipoFactor="Raro"', 'Base="mucho"', 'FormaPago="04; DROP"', 'SubTotal="-1"', 'Serie="'.str_repeat('S', 30).'"', 'Importe="caro"/>'],
        $xml,
    ));

    expect(count($odd->taxes))->toBe(2)
        ->and($odd->taxes[1])->toBe(taxRow(['scope' => 'concept', 'concept' => 0, 'base' => null, 'amount' => 576_000_000]))
        ->and($odd->paymentForm)->toBeNull()
        ->and($odd->subtotalCents)->toBeNull()
        ->and($odd->series)->toBeNull();
});

it('keeps a long description and identification to their length, and the name of a local tax trimmed', function (): void {
    $long = cfdiDetail('cfdi40-hotel', fn (string $xml): string => str_replace(['Descripcion="Desayuno"', 'ImpLocTrasladado="ISH"'], ['Descripcion="'.str_repeat('á', 1200).'"', 'ImpLocTrasladado="  Imp. s/Hospedaje 3.5% "'], $xml));

    expect(mb_strlen($long->concepts[1]['description']))->toBe(1000)
        ->and($long->taxes[3]['name'])->toBe('Imp. s/Hospedaje 3.5%');
});

it('stores the breakdown as it reads it back, the same', function (string $fixture): void {
    $breakdown = cfdiDetail($fixture);

    expect(CfdiBreakdown::fromArray($breakdown->toArray()))->toEqual($breakdown)
        ->and(json_decode((string) json_encode($breakdown->toArray()), true))->toBe($breakdown->toArray());
})->with(['cfdi40-hotel', 'cfdi40-flight', 'cfdi40-fees', 'cfdi33-mixed']);
