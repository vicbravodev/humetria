<?php

declare(strict_types=1);

use App\Support\Mxn;

mutates(Mxn::class);

it('writes cents as a table cell: symbol, thousands commas and always two decimals', function (int $cents, string $text): void {
    expect(Mxn::text($cents))->toBe($text);
})->with([
    'zero' => [0, '$0.00'],
    'centavos' => [5, '$0.05'],
    'one peso' => [100, '$1.00'],
    'thousands' => [796828, '$7,968.28'],
    'millions' => [123456789, '$1,234,567.89'],
    'negative centavos' => [-5, '-$0.05'],
    'negative' => [-420050, '-$4,200.50'],
]);

it('writes a loose amount with its code after a non-breaking space', function (): void {
    expect(Mxn::withCode(1284000))->toBe("\$12,840.00\u{A0}MXN")
        ->and(Mxn::withCode(-123450))->toBe("-\$1,234.50\u{A0}MXN");
});

it('writes the bare number for a CSV cell: no symbol, no thousands, two decimals', function (int $cents, string $plain): void {
    expect(Mxn::plain($cents))->toBe($plain);
})->with([
    'zero' => [0, '0.00'],
    'centavos' => [5, '0.05'],
    'thousands' => [123450, '1234.50'],
    'negative' => [-123450, '-1234.50'],
    'negative centavos' => [-5, '-0.05'],
]);
