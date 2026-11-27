<?php

declare(strict_types=1);

/*
 * The NOM-037 and Ley Silla screens speak the scale of the design system (docs/design-system/design-system.md,
 * «Tipografía», «Espacio, forma y profundidad» and «Iconos»): cards in radius-xl and p-6, padding on the 4 px scale,
 * sizes by their token, Lucide at its 1.75 px stroke, Figtree only and transitions of 100-150 ms ease-out. Each case
 * names the file and what it wrote by hand.
 */

function teleworkSeatingSource(string $path): string
{
    return (string) file_get_contents(__DIR__.'/../../resources/js/components/'.$path);
}

it('writes the NOM-037 and Ley Silla screens with the scale of the design system', function (string $path, string $byHand): void {
    expect(teleworkSeatingSource($path))->not->toContain($byHand);
})->with([
    // One section per center with notices: a fixed id repeats in the document; useId() gives each its own.
    'route notices with a fixed id' => ['telework/route-before.tsx', 'id="before"'],
    'route notices radius of 16' => ['telework/route-before.tsx', 'rounded-2xl'],
    'route notices padding of 22' => ['telework/route-before.tsx', 'p-[22px]'],
]);

it('names each route notice by useId', function (): void {
    expect(teleworkSeatingSource('telework/route-before.tsx'))->toContain('useId()');
});
