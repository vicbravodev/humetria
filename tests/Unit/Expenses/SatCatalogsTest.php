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
