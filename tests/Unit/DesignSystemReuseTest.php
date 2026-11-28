<?php

declare(strict_types=1);

/*
 * A piece of the design system is used, not copied: a copy drifts (another size, another radius) and a fix to the
 * piece never reaches it. Each case names the markup that gives a copy away and the component that replaces it.
 */

/** @return list<string> the files under resources/js, outside components/humetria and the shadcn primitives (components/ui), whose source matches */
function filesCopying(string $pattern): array
{
    $found = [];
    $files = frontendSourceFiles();

    foreach ($files as $file) {
        if (! str_contains((string) $file, '/components/humetria/')
            && ! str_contains((string) $file, '/components/ui/')
            && preg_match($pattern, (string) file_get_contents((string) $file)) === 1) {
            $found[] = $file->getFilename();
        }
    }

    sort($found);

    return $found;
}

it('draws an icon in its tile with IconTile', function (): void {
    expect(filesCopying('/size-10 (?:shrink-0 )?items-center justify-center rounded-lg bg-accent text-primary/'))->toBe([]);
});

it('draws a card with the card utility of app.css, as pantallas does with .card', function (): void {
    expect(filesCopying('/rounded-xl border bg-card/'))->toBe([]);
});

it('holds a form in a dialog with the FormDialog of the design system, not a copy of it', function (): void {
    expect(filesCopying('/export default function FormDialog\\b/'))->toBe([]);
});

it('writes a field for pesos with PesosInput: «$» before the number and «MXN» after it', function (): void {
    expect(filesCopying('/<InputGroupText[^>]*>\$<\/InputGroupText>/'))->toBe([]);
});

it('lets the field of pesos say the currency, never «(pesos)» in its label', function (): void {
    expect(filesCopying('/\(pesos\b/'))->toBe([]);
});
