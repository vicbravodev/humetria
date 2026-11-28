<?php

declare(strict_types=1);

/*
 * Color goes only through the design-system tokens (docs/design-system/): they switch with the dark theme and their
 * contrast is pinned by DesignSystemTest. Raw palette colors, white/black, hex and rgb/hsl/oklch literals bypass all that.
 *
 * Not scanned: generated code (actions, routes, wayfinder) and components/ui (shadcn primitives, adjusted separately
 * and lint-exempt).
 *
 * Arbitrary values only count when the value itself starts with a color function or hex, so the design system's float
 * shadow (`shadow-[0_8px_24px_rgb(...)]`, a shadow geometry that merely contains a color) stays allowed.
 */

const DESIGN_TOKENS_EXCLUDED = [
    'components/ui/',
    'actions/',
    'routes/',
    'wayfinder/',
];

const COLOR_PREFIXES = 'bg|text|border(?:-[xytrbles])?|ring(?:-offset)?|outline|fill|stroke|from|via|to|divide|placeholder|decoration|shadow|accent|caret';
const PALETTE = 'slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose';

/** @return list<string> */
function rawColorsIn(string $line): array
{
    $start = '(?<![\w\[-])';
    $patterns = [
        "/{$start}(?:".COLOR_PREFIXES.')-(?:(?:'.PALETTE.')-\d{2,3}|white|black)(?:\/\d+)?(?![\w-])/',
        "/{$start}(?:".COLOR_PREFIXES.')-\[(?:#|rgba?\(|hsla?\(|oklch\()[^\]]*\]/',
        '/\b(?:\w*[cC]olor|background|fill|stroke|border|outline)\s*:\s*[\'"`](?:#|rgba?\(|hsla?\(|oklch\()/',
    ];

    $found = [];
    foreach ($patterns as $pattern) {
        preg_match_all($pattern, $line, $matches);
        array_push($found, ...$matches[0]);
    }

    return $found;
}

it('recognises raw colors and lets design tokens through', function (string $line, bool $isRaw) {
    expect(rawColorsIn($line) !== [])->toBe($isRaw);
})->with([
    'palette text' => ['text-red-600', true],
    'palette in variant' => ['dark:hover:bg-neutral-800/50', true],
    'border side' => ['border-t-zinc-200', true],
    'stroke' => ['stroke-zinc-900', true],
    'white' => ['text-white', true],
    'black with opacity' => ['bg-black/50', true],
    'ring offset' => ['ring-offset-white', true],
    'gradient' => ['from-blue-500 to-indigo-600', true],
    'arbitrary hex' => ['text-[#f53003]', true],
    'arbitrary rgb' => ['bg-[rgb(1,2,3)]', true],
    'arbitrary oklch' => ['border-[oklch(0.5_0.1_20)]', true],
    'style hex' => ["style={{ color: '#fff' }}", true],
    'style background rgb' => ['style={{ backgroundColor: "rgb(0,0,0)" }}', true],
    'destructive token' => ['text-destructive', false],
    'opacity on token' => ['bg-primary/10', false],
    'input token' => ['border-input', false],
    'text size' => ['text-base text-sm', false],
    'stroke width' => ['stroke-2', false],
    'ring width' => ['ring-2 ring-offset-2', false],
    'outline offset' => ['outline-offset-2', false],
    'to inside words' => ['go to-do list, from-scratch', false],
    'float shadow' => ['shadow-[0_8px_24px_rgb(0_0_0/0.08)]', false],
    'style token' => ["style={{ color: 'var(--primary)' }}", false],
    'palette name as word' => ['const red = 3; text-redacted', false],
]);

it('uses no raw colors in the frontend', function () {
    $root = realpath(__DIR__.'/../../resources/js');
    $violations = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr($file->getPathname(), strlen($root) + 1);

        if (! preg_match('/\.tsx?$/', $path) || array_filter(DESIGN_TOKENS_EXCLUDED, fn (string $excluded): bool => str_starts_with($path, $excluded))) {
            continue;
        }

        foreach (file($file->getPathname()) ?: [] as $number => $line) {
            foreach (rawColorsIn($line) as $match) {
                $violations[] = "resources/js/{$path}:".($number + 1).": {$match}";
            }
        }
    }

    expect($violations)->toBe([]);
});

// The two small sizes of the type scale go by their token (resources/css/app.css, docs/design-system/tokens-shadcn.md):
// text-caption is 13/18 and text-meta 15/22. Written by hand they drift (13 px with a 16 px leading, 15 px with none).
// components/ui stays out, as above: the shadcn primitives keep their own spelling, pinned by ShadcnAdjustmentsTest.
it('writes the caption and meta sizes with their tokens', function (): void {
    $offenders = [];
    $files = frontendSourceFiles();

    foreach ($files as $file) {
        if (! str_contains((string) $file, '/components/ui/')
            && preg_match('/text-\[(?:13|15)px\]/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([]);
});

// The type scale is closed (tokens-shadcn.md, «Escala tipográfica»; decisiones.md, «Acabado fino y movimiento»): 13, 14,
// 15, 16, 18, 20, 24, 30, 32 (KPI) and 36 px, by name or written in px or rem. 12, 17, 22, 26 and the like fold to their
// step. Only the public site (landing and blog) has display sizes above 36 px, its hero and section titles
// (landing-layout.ts); a print-only size is paper, not screen (the DEMO watermark).
const TYPE_SCALE_PX = [13, 14, 15, 16, 18, 20, 24, 30, 32, 36];
const TYPE_SCALE_NAMES = ['caption', 'meta', 'sm', 'base', 'lg', 'xl', '2xl', '3xl', '4xl'];
const TYPE_DISPLAY_DIRECTORIES = ['components/landing/', 'components/blog/'];

/** @return list<string> */
function offScaleSizesIn(string $source, bool $display): array
{
    preg_match_all('/(?<![\w-])((?:[\w\[\]@-]+:)*)text-(?:\[(\d+(?:\.\d+)?)(px|rem)\]|(xs|[5-9]xl))(?![\w-])/', $source, $matches, PREG_SET_ORDER);
    $found = [];

    foreach ($matches as $match) {
        if (str_contains($match[1], 'print:')) {
            continue;
        }

        $px = ($match[4] ?? '') === ''
            ? (float) $match[2] * ($match[3] === 'rem' ? 16 : 1)
            : ['xs' => 12, '5xl' => 48, '6xl' => 60, '7xl' => 72, '8xl' => 96, '9xl' => 128][$match[4]];

        if (! in_array($px, TYPE_SCALE_PX, false) && ! ($display && $px > 36)) {
            $found[] = $match[0];
        }
    }

    return $found;
}

it('recognises sizes off the type scale', function (string $source, bool $display, array $found): void {
    expect(offScaleSizesIn($source, $display))->toBe($found);
})->with([
    'named steps' => ['text-caption text-meta text-sm text-base text-lg text-xl text-2xl text-3xl text-4xl', false, []],
    'steps in px and rem' => ['text-[13px] text-[32px] text-[2rem] md:text-[36px]', false, []],
    '12 px by name' => ['text-xs', false, ['text-xs']],
    'off steps in px' => ['text-[17px] sm:text-[26px] text-[22px]', false, ['text-[17px]', 'sm:text-[26px]', 'text-[22px]']],
    'off steps in rem' => ['text-[1.0625rem] text-[1.625rem]', false, ['text-[1.0625rem]', 'text-[1.625rem]']],
    'display in the panel' => ['text-[40px] text-5xl', false, ['text-[40px]', 'text-5xl']],
    'display on the public site' => ['text-[56px] lg:text-5xl', true, []],
    'off steps on the public site still fold' => ['text-[17px] text-xs', true, ['text-[17px]', 'text-xs']],
    'print only' => ['print:text-9xl', false, []],
    'relative to the parent' => ['text-[0.9em]', false, []],
    'colors and alignment' => ['text-primary text-center text-balance', false, []],
]);

it('sizes text only with the steps of the type scale', function (): void {
    $root = realpath(__DIR__.'/../../resources/js');
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file->getRealPath(), strlen((string) $root) + 1);

        if (! preg_match('/\.tsx?$/', $path) || array_filter(DESIGN_TOKENS_EXCLUDED, fn (string $excluded): bool => $excluded !== 'components/ui/' && str_starts_with($path, $excluded))) {
            continue;
        }

        $display = array_filter(TYPE_DISPLAY_DIRECTORIES, fn (string $directory): bool => str_starts_with($path, $directory)) !== [];

        foreach (offScaleSizesIn((string) file_get_contents((string) $file), $display) as $size) {
            $offenders[] = "{$path}: {$size}";
        }
    }

    expect($offenders)->toBe([]);
});
