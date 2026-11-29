<?php

declare(strict_types=1);

use App\Modules\Expenses\Support\SatCatalogs;

mutates(SatCatalogs::class);

it('names a code of the SAT with its catalog, shows one it does not know alone, and nothing without one', function (): void {
    expect(SatCatalogs::paymentForm('04'))->toBe('04 · Tarjeta de crédito')
        ->and(SatCatalogs::paymentForm('28'))->toBe('28 · Tarjeta de débito')
        ->and(SatCatalogs::paymentForm('77'))->toBe('77')
        ->and(SatCatalogs::paymentForm(null))->toBeNull()
        ->and(SatCatalogs::paymentMethod('PPD'))->toBe('PPD · Pago en parcialidades o diferido')
        ->and(SatCatalogs::use('S01'))->toBe('S01 · Sin efectos fiscales')
        ->and(SatCatalogs::use('D01'))->toBe('D01');
});

it('names each form of payment as the catalog c_FormaPago of the SAT does', function (string $code, string $name): void {
    expect(SatCatalogs::paymentForm($code))->toBe("{$code} · {$name}");
})->with([
    ['01', 'Efectivo'], ['02', 'Cheque nominativo'], ['03', 'Transferencia electrónica'], ['04', 'Tarjeta de crédito'],
    ['05', 'Monedero electrónico'], ['06', 'Dinero electrónico'], ['08', 'Vales de despensa'], ['12', 'Dación en pago'],
    ['13', 'Pago por subrogación'], ['14', 'Pago por consignación'], ['15', 'Condonación'], ['17', 'Compensación'],
    ['23', 'Novación'], ['24', 'Confusión'], ['25', 'Remisión de deuda'], ['26', 'Prescripción o caducidad'],
    ['27', 'A satisfacción del acreedor'], ['28', 'Tarjeta de débito'], ['29', 'Tarjeta de servicios'],
    ['30', 'Aplicación de anticipos'], ['31', 'Intermediario pagos'], ['99', 'Por definir'],
]);

it('names each method of payment as the catalog c_MetodoPago of the SAT does', function (string $code, string $name): void {
    expect(SatCatalogs::paymentMethod($code))->toBe("{$code} · {$name}");
})->with([
    ['PUE', 'Pago en una sola exhibición'], ['PPD', 'Pago en parcialidades o diferido'],
]);

it('names each use of the CFDI of travel expenses as the catalog c_UsoCFDI of the SAT does', function (string $code, string $name): void {
    expect(SatCatalogs::use($code))->toBe("{$code} · {$name}");
})->with([
    ['G01', 'Adquisición de mercancías'], ['G02', 'Devoluciones, descuentos o bonificaciones'], ['G03', 'Gastos en general'],
    ['I06', 'Comunicaciones telefónicas'], ['I08', 'Otra maquinaria y equipo'], ['S01', 'Sin efectos fiscales'],
]);
