<?php

declare(strict_types=1);

/*
 * A secondary control of the panel also takes a touch 44 px tall (docs/design-system/design-system.md, `touch-min`):
 * what shows smaller extends its area. These are the ones the audit of 2026-11-26 found below it.
 */

dataset('secondary controls', [
    // «Quitar {centro}» in the chip of a chosen work center (and of every chosen thing, ChosenChip): 24 px to the eye.
    'humetria/chosen-chip.tsx' => ['humetria/chosen-chip.tsx', 'touch-hit'],
    // The tabs of the participation per group (and of every view, links or buttons): 38 px to the eye, 44 with the area
    // CountTabs gives, now that the participation draws them with it.
    'humetria/count-tabs.tsx' => ['humetria/count-tabs.tsx', 'before:-inset-y-[3px]'],
    // The checkbox rows of the channels: as tall as their text.
    'tenancy/company-channels-form.tsx' => ['tenancy/company-channels-form.tsx', 'flex min-h-11 items-center gap-3'],
    'tenancy/whatsapp-channel-row.tsx' => ['tenancy/whatsapp-channel-row.tsx', 'flex min-h-11 items-center gap-3'],
]);

it('gives a secondary control of the panel a touch area of 44 px', function (string $file, string $area): void {
    expect(file_get_contents(__DIR__.'/../../resources/js/components/'.$file))->toBeString()->toContain($area);
})->with('secondary controls');

it('keeps the levels of access at 44 px on every width', function (): void {
    // Its group clips what grows outside a level, so the level itself stays 44 px tall.
    expect(file_get_contents(__DIR__.'/../../resources/js/components/tenancy/level-control.tsx'))
        ->toBeString()
        ->toContain('min-h-11')
        ->not->toContain('sm:min-h-9');
});
