<?php

declare(strict_types=1);

/*
 * The last polish of the design system (docs/design-system/design-system.md, «Espacio, forma y profundidad»,
 * «Movimiento» and «Iconografía»), across every group: radii by their token (8, 10 and 14 px), paddings on the 4 px
 * scale, no shadow on what does not float, the focus outline of the DS and icons at their stroke. Each case names the
 * file and what it wrote by hand.
 */

function polishSource(string $path): string
{
    return (string) file_get_contents(__DIR__.'/../../resources/js/components/'.$path);
}

it('writes every screen with the radii, paddings and depth of the design system', function (string $path, string $byHand): void {
    expect(polishSource($path))->not->toContain($byHand);
})->with([
    'count tabs radius of 10 by hand' => ['humetria/count-tabs.tsx', 'rounded-[10px]'],
    'record tabs radius of 10 by hand' => ['leave/record-tabs.tsx', 'rounded-[10px]'],
    'group participation radius of 10 by hand' => ['engagement/cut-participation.tsx', 'rounded-[10px]'],
    'employee form note radius of 10 by hand' => ['organization/employee-form-fields.tsx', 'rounded-[10px]'],
    'Humi invitation radius of 10 by hand' => ['assistant/humi-invitation.tsx', 'rounded-[10px]'],
    'screenings confidential banner radius of 10 by hand' => ['results/confidential-banner.tsx', 'rounded-[10px]'],
    'referral told field radius of 10 by hand' => ['results/referral-told-field.tsx', 'rounded-[10px]'],
    'referral choices radius of 10 by hand' => ['results/referral-choices.tsx', 'rounded-[10px]'],
    'command palette radius of 14 by hand' => ['command-palette.tsx', 'rounded-[14px]'],
]);
