<?php

declare(strict_types=1);

/*
 * The seal «hecho con humetría» takes to the landing, measured (utm_source=sello). The landing is the same origin and PostHog
 * measures it: without `noreferrer` the address of the page it was on (a survey's token, a shared report's) would travel as
 * the referrer. Every linked seal opens apart and sends none; the URL carries the surface, never the company.
 */
function sealLinkSources(): array
{
    $root = dirname(__DIR__, 2);
    $files = [];

    foreach ([...frontendSourceFiles(), ...array_map(fn (string $path): SplFileInfo => new SplFileInfo($path), glob($root.'/resources/views/vendor/mail/*/*.blade.php') ?: [])] as $file) {
        $code = (string) file_get_contents($file->getPathname());

        if (str_contains($code, 'utm_source=sello') || str_contains($code, 'sealUrl(')) {
            $files[substr($file->getPathname(), strlen($root) + 1)] = $code;
        }
    }

    return $files;
}

it('opens every linked seal apart, sending no referrer', function (): void {
    $links = 0;

    foreach (sealLinkSources() as $path => $code) {
        preg_match_all('/<a\b(?:=>|[^>])*?(?:sealUrl\(|\$sealUrl|utm_source=sello)(?:=>|[^>])*>/s', $code, $anchors);

        foreach ($anchors[0] as $anchor) {
            $links++;
            expect([$path => $anchor])->each->toContain('rel="noopener noreferrer"', 'target="_blank"');
        }
    }

    expect($links)->toBeGreaterThanOrEqual(2);
});

it('builds the address of the seal in one place, from the surface alone', function (): void {
    $builders = array_keys(array_filter(sealLinkSources(), fn (string $code): bool => str_contains($code, 'utm_source=sello')));
    $lib = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/lib/seal.ts');

    expect($builders)->toEqualCanonicalizing(['resources/js/lib/seal.ts', 'resources/views/vendor/mail/html/message.blade.php', 'resources/views/vendor/mail/text/message.blade.php'])
        ->and($lib)->toContain('export function sealUrl(surface: SealSurface): string')
        ->not->toMatch('/tenant|slug|company/i');
});

it('keeps the seal a plain image on the wall, with no network and in the middle of a survey', function (string $path): void {
    $code = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/'.$path);

    expect($code)->toContain('kind="seal"')->not->toContain('sealUrl(')->not->toMatch('/<Seal\b[^>]*\blink=/');
})->with([
    // The frame of the tablet on the wall: the kiosk's code and its «Documentos por firmar».
    'components/humetria/wall-frame.tsx',
    'components/attendance/offline-frame.tsx',
]);
