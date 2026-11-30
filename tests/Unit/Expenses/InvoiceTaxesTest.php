<?php

declare(strict_types=1);

use App\Modules\Expenses\Data\CfdiBreakdown;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\InvoiceTaxes;
use Tests\TestCase;

uses(TestCase::class);

mutates(InvoiceTaxes::class);

// What accounting reads of an invoice at a glance (investigación §5.a, derivados): the bases and IVA by rate, IEPS, what was
// withheld, the lodging tax, the TUA, what has no tax and the tip, in cents; never recalculated from a rate.

/** @param  array<string, string>  $replace */
function taxesOf(string $fixture, array $replace = []): InvoiceTaxes
{
    $xml = strtr((string) file_get_contents(dirname(__DIR__, 2)."/Fixtures/expenses/{$fixture}.xml"), $replace);

    return InvoiceTaxes::of(CfdiReader::read($xml)->breakdown ?? throw new LogicException('no breakdown'));
}

it('sums the IVA of the hotel at 16 % and its lodging tax by its name', function (): void {
    $hotel = taxesOf('cfdi40-hotel');

    expect([$hotel->iva16Base, $hotel->iva16, $hotel->iva8, $hotel->iva0Base, $hotel->exemptBase])->toBe([3820_00, 611_20, 0, 0, 0])
        ->and([$hotel->lodging, $hotel->otherLocal, $hotel->localWithheld, $hotel->nonObject])->toBe([126_00, 0, 0, 0])
        ->and($hotel->localLines)->toBe([['name' => 'ISH', 'kind' => 'transferred', 'amount' => 126_00, 'lodging' => true]]);
});

it('knows the lodging tax by any of its names, without accents nor capitals, and nothing else as it', function (string $name, bool $lodging): void {
    $hotel = taxesOf('cfdi40-hotel', ['ImpLocTrasladado="ISH"' => "ImpLocTrasladado=\"{$name}\""]);

    expect($hotel->lodging)->toBe($lodging ? 126_00 : 0)
        ->and($hotel->otherLocal)->toBe($lodging ? 0 : 126_00);
})->with([
    ['ISH', true], ['ish 3.5%', true], ['IMPUESTO SOBRE HOSPEDAJE', true], ['Imp. s/Hospedaje', true], ['IMP. HOSPEDAJE', true], ['Impuesto Hospédaje', true],
    ['Cedular', false], ['FISH', false], ['Ishmael', false],
]);

it('takes the 8 % and the 0 % of the border apart, and the discount', function (): void {
    $border = taxesOf('cfdi40-border');

    expect([$border->iva16, $border->iva8Base, $border->iva8, $border->iva0Base])->toBe([0, 900_00, 72_00, 50_00]);
});

it('sums what was withheld by tax, from the summary', function (): void {
    $fees = taxesOf('cfdi40-fees');

    expect([$fees->isrWithheld, $fees->ivaWithheld, $fees->iepsWithheld, $fees->iva16])->toBe([300_00, 320_00, 0, 480_00]);
});

it('takes an exempt base from the summary of 4.0, and from the concepts of 3.3, whose summary leaves it out', function (): void {
    $old = taxesOf('cfdi33-mixed');

    expect(taxesOf('cfdi40-exempt')->exemptBase)->toBe(30_00)
        ->and([$old->exemptBase, $old->iva16Base, $old->iva16, $old->nonObject])->toBe([50_00, 100_00, 16_00, 100_00]);
});

it('takes the tip in the invoice, and its amount as without tax', function (): void {
    $tip = taxesOf('cfdi40-restaurant-tip');

    expect([$tip->tip, $tip->nonObject])->toBe([150_00, 150_00])
        ->and(taxesOf('cfdi40-restaurant-tip', ['Descripcion="Propina"' => 'Descripcion="PROPINA del mesero"'])->tip)->toBe(150_00)
        ->and(taxesOf('cfdi40-restaurant-tip', ['Descripcion="Propina"' => 'Descripcion="Servicio"'])->tip)->toBe(0)
        ->and(taxesOf('cfdi40-restaurant-tip', ['ObjetoImp="01"' => 'ObjetoImp="03"'])->tip)->toBe(0);
});

it('rounds what concepts add up to the cent (the gasoline of six decimals)', function (): void {
    $fuel = taxesOf('cfdi40-fuel', ['Importe="862.068960" ObjetoImp="02">' => 'Importe="862.068960" ObjetoImp="01">', '<cfdi:Impuestos><cfdi:Traslados><cfdi:Traslado Base="862.068960" Impuesto="002" TipoFactor="Tasa" TasaOCuota="0.160000" Importe="137.931034"/></cfdi:Traslados></cfdi:Impuestos>' => '']);

    expect($fuel->nonObject)->toBe(862_07)
        ->and($fuel->fuelPermits)->toBe(['PL/00000/EXP/ES/2015-000123']);
});

it('says the TUA and the other charges of an airline, and adds IEPS of any factor without counting a fee as a base', function (): void {
    $flight = taxesOf('cfdi40-flight');
    $fuel = taxesOf('cfdi40-fuel', ['<cfdi:Traslado Base="862.07"' => '<cfdi:Traslado Base="40.000000" Impuesto="003" TipoFactor="Cuota" TasaOCuota="5.657900" Importe="226.32"/><cfdi:Traslado Base="862.07"']);

    expect([$flight->tua, $flight->otherCharges])->toBe([520_00, 150_00])
        ->and([$fuel->ieps, $fuel->iva16Base])->toBe([226_32, 862_07])
        ->and($fuel->otherDetail)->toBe('IEPS cuota 5.6579: 226.32');
});

it('reads nothing of taxes in an invoice without them', function (): void {
    $bare = InvoiceTaxes::of(new CfdiBreakdown('4.0', '2026-11-01', null, null, null, null, null, null, null, null, null, null, null, null, null, null, null, null, null, null, null, [], [], []));

    expect([$bare->iva16, $bare->exemptBase, $bare->ieps, $bare->isrWithheld, $bare->lodging, $bare->tua, $bare->tip, $bare->otherDetail])->toBe([0, 0, 0, 0, 0, 0, 0, ''])
        ->and($bare->ivaLines)->toBe([]);
});

it('lists the IVA by rate as accounting reads it: 16 %, 8 %, 0 % and exempt, each with its base', function (): void {
    expect(taxesOf('cfdi40-border')->ivaLines)->toBe([
        ['label' => 'IVA 8 %', 'base' => 900_00, 'amount' => 72_00],
        ['label' => 'IVA 0 %', 'base' => 50_00, 'amount' => 0],
    ])->and(taxesOf('cfdi33-mixed')->ivaLines)->toBe([
        ['label' => 'IVA 16 %', 'base' => 100_00, 'amount' => 16_00],
        ['label' => 'IVA exento', 'base' => 50_00, 'amount' => null],
    ]);
});
