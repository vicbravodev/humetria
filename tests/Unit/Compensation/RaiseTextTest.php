<?php

declare(strict_types=1);

use App\Modules\Compensation\Models\Scenario;
use App\Modules\Compensation\Support\RaiseText;

mutates(RaiseText::class);

/** @param  array<string, mixed>  $attributes */
function raiseOf(array $attributes): string
{
    return RaiseText::of(new Scenario($attributes));
}

it('says one raise for both groups when the trusted copy the unionized one, and two when they have their own', function (): void {
    expect(raiseOf(['group_changes' => ['unionized' => 575, 'trusted' => null]]))->toBe('5.75 % sindicalizados y confianza')
        ->and(raiseOf(['group_changes' => ['unionized' => 575, 'trusted' => 300]]))->toBe('5.75 % sindicalizados · 3 % confianza')
        ->and(raiseOf(['raise_unit' => 'amount', 'group_changes' => ['unionized' => 60_800, 'trusted' => null]]))->toBe('$608.00 al mes a sindicalizados y confianza');
});

it('names only the group of an average payroll, which has one', function (): void {
    $average = ['source' => 'average', 'average_group' => 'unionized'];

    expect(raiseOf([...$average, 'group_changes' => ['unionized' => 600, 'trusted' => null]]))->toBe('6 % sindicalizados')
        ->and(raiseOf([...$average, 'average_group' => 'trusted', 'group_changes' => ['unionized' => null, 'trusted' => 300]]))->toBe('3 % confianza')
        ->and(raiseOf([...$average, 'raise_unit' => 'amount', 'group_changes' => ['unionized' => 60_800, 'trusted' => null]]))->toBe('$608.00 al mes a sindicalizados');
});

it('writes the same raise with MXN after each amount, for where it shows outside a table', function (Scenario $scenario, string $expected): void {
    expect(RaiseText::withCode($scenario))->toBe($expected);
})->with([
    'pesos to both' => [fn (): Scenario => new Scenario(['raise_unit' => 'amount', 'group_changes' => ['unionized' => 60_800, 'trusted' => null]]), "\$608.00\u{A0}MXN al mes a sindicalizados y confianza"],
    'pesos to each' => [fn (): Scenario => new Scenario(['raise_unit' => 'amount', 'group_changes' => ['unionized' => 60_800, 'trusted' => 30_000]]), "\$608.00\u{A0}MXN al mes a sindicalizados · \$300.00\u{A0}MXN al mes a confianza"],
    'pesos of an average' => [fn (): Scenario => new Scenario(['source' => 'average', 'average_group' => 'unionized', 'raise_unit' => 'amount', 'group_changes' => ['unionized' => 60_800, 'trusted' => null]]), "\$608.00\u{A0}MXN al mes a sindicalizados"],
    'a percent has no amount' => [fn (): Scenario => new Scenario(['group_changes' => ['unionized' => 575, 'trusted' => 300]]), '5.75 % sindicalizados · 3 % confianza'],
]);
