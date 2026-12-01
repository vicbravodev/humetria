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

// The type steps outside Tailwind's own scale go by their token (resources/css/app.css, docs/design-system/tokens-shadcn.md):
// text-caption 13/18, text-meta 15/22, text-lead 17/24, text-question 20/30, text-title-portal 26/34 and
// text-report-title 44/52. Written by hand they drift (13 px with a 16 px leading, 15 px with none, 17 px with 24, 26 or
// 28, 20 or 22 px with a 30 px leading, 26 px with 32 or 34). 22 and 19 px are no step at all: side panel titles go in h2
// (text-2xl, 24/32) by the design system; the complaint form's step titles and the verdict sentences were moved there
// too, as the nearest step. 11 and 12 px are below caption, the minimum of the system (tokens.json).
// components/ui stays out, as above: the shadcn primitives keep their own spelling, pinned by ShadcnAdjustmentsTest.
const HAND_WRITTEN_SIZE = '/text-\[(?:11|12|13|15|17|19|22|26|44)px\]|leading-\[(?:30px|1\.875rem)\]/';

/** A file that keeps a hand-written size, with the reason no step of the scale fits it. */
const HAND_WRITTEN_SIZE_EXCEPTIONS = [
    'components/landing/landing-layout.ts' => 'The public site\'s hero title (44 → 56 px): the app scale has no step for it.',
];

it('writes the type steps outside Tailwind\'s scale with their tokens', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (! str_starts_with($path, 'components/ui/')
            && ! array_key_exists($path, HAND_WRITTEN_SIZE_EXCEPTIONS)
            && preg_match(HAND_WRITTEN_SIZE, (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

it('keeps only exceptions that still write a size by hand', function (string $path): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/'.$path))->toMatch(HAND_WRITTEN_SIZE);
})->with(array_keys(HAND_WRITTEN_SIZE_EXCEPTIONS));

// A side panel's title (SheetTitle, FormSheet) goes in h2, 24/32 (design-system.md, «Tipografía»), or is only for
// screen readers. components/ui stays out, as above.
it('titles every side panel in h2', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles('components') as $file) {
        if (str_contains((string) $file, '/components/ui/')) {
            continue;
        }

        $source = (string) preg_replace('/<SheetHeader className="sr-only">\s*<SheetTitle/', '', (string) file_get_contents((string) $file));
        preg_match_all('/<SheetTitle(?:\s+className="([^"]*)")?/', $source, $titles);

        foreach ($titles[1] as $classes) {
            if (! in_array('text-2xl', explode(' ', $classes), true) && ! in_array('sr-only', explode(' ', $classes), true)) {
                $offenders[] = $file->getFilename().": {$classes}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

// The type steps that live as Tailwind tokens in app.css @theme carry the size and leading tokens.json gives them, so
// `text-lead` or `text-title-portal` can't drift from the design system's single source.
it('puts the type steps of tokens.json in app.css with their size and leading', function (string $step): void {
    $tokens = json_decode((string) file_get_contents(__DIR__.'/../../docs/design-system/tokens.json'), true, flags: JSON_THROW_ON_ERROR);
    $css = (string) file_get_contents(__DIR__.'/../../resources/css/app.css');
    $styles = collect(data_get($tokens, 'type.groups.*.styles'))->flatten(1)->keyBy('name');
    $rem = fn (string $pixels): string => rtrim(rtrim(sprintf('%.4f', (float) $pixels / 16), '0'), '.').'rem';

    expect($css)
        ->toContain("--text-{$step}: ".$rem((string) data_get($styles->get($step), 'fontSize')).';')
        ->toContain("--text-{$step}--line-height: ".$rem((string) data_get($styles->get($step), 'lineHeight')).';');
})->with(['caption', 'lead', 'question', 'h1', 'h3', 'card-title', 'title-portal', 'report-title', 'kpi']);

// Titles and figures take their weight and tracking from the token alone (no font-semibold next to text-title-portal), so
// those two lines of app.css are what keeps every portal title at 600 and −0.01em.
it('gives the title and figure steps the weight and tracking of tokens.json', function (string $step): void {
    $tokens = json_decode((string) file_get_contents(__DIR__.'/../../docs/design-system/tokens.json'), true, flags: JSON_THROW_ON_ERROR);
    $style = collect(data_get($tokens, 'type.groups.*.styles'))->flatten(1)->firstWhere('name', $step);

    expect((string) file_get_contents(__DIR__.'/../../resources/css/app.css'))
        ->toContain("--text-{$step}--font-weight: ".data_get($style, 'fontWeight').';')
        ->toContain("--text-{$step}--letter-spacing: ".data_get($style, 'letterSpacing').';');
})->with(['caption', 'h1', 'title-portal', 'report-title', 'kpi']);

// The question of a survey (20/30, 500) has no tracking of its own in tokens.json: only its weight comes with the token.
it('gives the question step the weight of tokens.json', function (): void {
    $tokens = json_decode((string) file_get_contents(__DIR__.'/../../docs/design-system/tokens.json'), true, flags: JSON_THROW_ON_ERROR);
    $style = collect(data_get($tokens, 'type.groups.*.styles'))->flatten(1)->firstWhere('name', 'question');

    expect((string) file_get_contents(__DIR__.'/../../resources/css/app.css'))
        ->toContain('--text-question--font-weight: '.data_get($style, 'fontWeight').';');
});

// A KPI figure goes in text-kpi (32/40, 600, −0.01em), inside KpiCard or by itself (design-system.md, «Tipografía»):
// written by hand it drifts from 28 to 48 px. What gives one away is a class string with tabular figures and a size
// above text-2xl; a title never carries tabular-nums. A size and tabular-nums in two strings of one cn() slip past.
/** @return list<string> the class strings of the source that write a KPI figure by hand */
function kpiFiguresByHand(string $source): array
{
    preg_match_all('/"[^"\n]*"|\'[^\'\n]*\'|`[^`]*`/', $source, $strings);

    return array_values(array_filter($strings[0], fn (string $classes): bool => preg_match('/(?<![\w-])tabular-nums(?![\w-])/', $classes) === 1
        && preg_match('/(?<![\w-])text-(?:\[(?:2[89]|[34]\d)px\]|[345]xl)(?![\w-])/', $classes) === 1));
}

it('recognises a KPI figure written by hand and lets the kpi step through', function (string $source, bool $byHand): void {
    expect(kpiFiguresByHand($source) !== [])->toBe($byHand);
})->with([
    'pixels' => ['<p className="text-[40px] leading-[48px] font-semibold tabular-nums">', true],
    'scale step' => ["'text-3xl font-semibold tabular-nums'", true],
    'responsive' => ['`font-semibold tabular-nums sm:text-5xl`', true],
    'kpi step' => ['<p className="text-kpi tabular-nums">', false],
    'title' => ['<h1 className="text-3xl leading-10 font-semibold">', false],
    'small figure' => ['<dd className="text-2xl font-semibold tabular-nums">', false],
    'table cell' => ['<td className="text-right tabular-nums">', false],
    'larger word' => ['"text-[40px]-ish tabular-numsy"', false],
]);

/** A file that keeps a big figure by hand, with the reason it is not a KPI. */
const KPI_BY_HAND_EXCEPTIONS = [
    'components/attendance/correction-ask.tsx' => 'The time a correction asks for, read as a clock next to its mark, not a KPI.',
    'components/attendance/kiosk-header.tsx' => 'The kiosk\'s clock, read from across the room: a clock, not a KPI.',
    'components/attendance/punch-done.tsx' => 'The time of the mark just taken, the answer of the screen (design-system.md, «Portal de la persona trabajadora»): a clock, not a KPI.',
    'components/worker-access/home-day-card.tsx' => 'The running timer of the day on the portal\'s home: a clock, not a KPI.',
];

it('writes every KPI figure in text-kpi', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (! str_starts_with($path, 'components/ui/')
            && ! array_key_exists($path, KPI_BY_HAND_EXCEPTIONS)
            && kpiFiguresByHand((string) file_get_contents((string) $file)) !== []) {
            $offenders[] = $path;
        }
    }

    sort($offenders);

    expect($offenders)->toBe([]);
});

it('keeps only KPI exceptions that still write a figure by hand', function (string $path): void {
    expect(kpiFiguresByHand((string) file_get_contents(__DIR__.'/../../resources/js/'.$path)))->not->toBe([]);
})->with(array_keys(KPI_BY_HAND_EXCEPTIONS));

// A title in 30 px is h1 (30/38, 600, −0.01em) and goes by its token: written by hand it drifted to a 40 px leading and
// −0.015em (CertificateSheet, the verdicts of the setup flow). The public site keeps its own scale; components/ui stays out.
/** A file that keeps 30 px by hand, with the reason it is not a title. */
const H1_BY_HAND_EXCEPTIONS = [
    'components/attendance/correction-ask.tsx' => 'The time a correction asks for, read as a clock next to its mark: not a title.',
];

it('writes every 30 px title with text-h1', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (! str_starts_with($path, 'components/ui/')
            && ! str_starts_with($path, 'components/landing/')
            && ! str_starts_with($path, 'components/blog/')
            && ! array_key_exists($path, H1_BY_HAND_EXCEPTIONS)
            && preg_match('/(?<![\w-])text-(?:3xl|\[30px\])(?![\w-])/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $path;
        }
    }

    sort($offenders);

    expect($offenders)->toBe([]);
});

// A title in 20 px is h3 (20/28, 600) and goes by its token: by hand it came as text-xl with and without leading-7 and with
// and without a tracking of −0.01em, the shadcn dialog's title included. tokens.json gives h3 no tracking of its own, like h2
// and card-title: only the titles of 26 px or more (h1, title-portal, report-title) and the figures carry −0.01em.
it('gives h3 the weight of tokens.json and no tracking of its own', function (): void {
    $tokens = json_decode((string) file_get_contents(__DIR__.'/../../docs/design-system/tokens.json'), true, flags: JSON_THROW_ON_ERROR);
    $style = collect(data_get($tokens, 'type.groups.*.styles'))->flatten(1)->firstWhere('name', 'h3');
    $css = (string) file_get_contents(__DIR__.'/../../resources/css/app.css');

    expect(data_get($style, 'letterSpacing'))->toBeNull()
        ->and($css)->toContain('--text-h3--font-weight: '.data_get($style, 'fontWeight').';')
        ->and($css)->not->toContain('--text-h3--letter-spacing');
});

/** A file that keeps text-xl by hand, with the reason it is not a title. */
const TEXT_XL_EXCEPTIONS = [
    'components/attendance/kiosk-code-panel.tsx' => 'The instructions of the kiosk, 20 → 24 px, read from a few steps away like what is printed: not a title.',
    'components/attendance/kiosk-offline.tsx' => 'The sentence of the kiosk without network, in 400, read from a few steps away: not a title.',
    'components/settings/profile-form.tsx' => 'The initials inside the 64 px avatar of the profile: not a title.',
    'components/complaints-public/code-row.tsx' => 'The reference and the key a person copies, in font-mono, read character by character: not a title.',
    'components/compensation/report-liability.tsx' => 'A figure of a row of figures, under kpi, with tabular-nums: not a title.',
    'components/compensation/scenario-start-row.tsx' => 'The cost of a scenario at the end of its row, with tabular-nums: not a title.',
];

it('writes every 20 px title with text-h3', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);
        $source = (string) file_get_contents((string) $file);

        if (str_starts_with($path, 'components/landing/') || str_starts_with($path, 'components/blog/')) {
            continue;
        }

        if ((! array_key_exists($path, TEXT_XL_EXCEPTIONS) && preg_match('/(?<![\w:-])text-xl(?![\w-])/', $source) === 1)
            || preg_match('/["\'`][^"\'`\n]*(?<![\w-])text-h3(?![\w-])[^"\'`\n]*(?<![\w:-])(?:font-semibold|leading-\S+|tracking-\S+)[^"\'`\n]*["\'`]|["\'`][^"\'`\n]*(?<![\w:-])(?:font-semibold|leading-\S+|tracking-\S+)[^"\'`\n]*(?<![\w-])text-h3(?![\w-])/', $source) === 1) {
            $offenders[] = $path;
        }
    }

    sort($offenders);

    expect($offenders)->toBe([])
        ->and((string) file_get_contents(__DIR__.'/../../resources/js/components/ui/dialog.tsx'))->toContain('"text-h3"')->not->toContain('text-xl');
});

it('keeps only text-xl exceptions that still write it', function (string $path): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/'.$path))->toMatch('/(?<![\w:-])text-xl(?![\w-])/');
})->with(array_keys(TEXT_XL_EXCEPTIONS));

// caption (13/18, 500, 0.02em) brings its weight and tracking from the token, like the titles: a weight or a tracking
// beside it is how it drifted (0.025em with tracking-wide, 0.06em, 600). A hint at 400 under a label is small (text-sm),
// not a lighter caption. components/ui stays out, as above; the public site keeps its own scale.
/** @return list<string> the class strings of the source that put a weight or a tracking next to text-caption */
function captionsWithTheirOwnLook(string $source): array
{
    preg_match_all('/"[^"\n]*"|\'[^\'\n]*\'|`[^`]*`/', $source, $strings);

    return array_values(array_filter($strings[0], fn (string $classes): bool => preg_match('/(?<![\w-])text-caption(?![\w-])/', $classes) === 1
        && preg_match('/(?<![\w-])(?:tracking-\S+|font-(?:normal|medium|semibold|bold))(?![\w-])/', $classes) === 1));
}

it('recognises a caption with a look of its own', function (string $source, bool $own): void {
    expect(captionsWithTheirOwnLook($source) !== [])->toBe($own);
})->with([
    'wide tracking' => ['<p className="text-caption tracking-wide uppercase">', true],
    'semibold' => ["'text-caption font-semibold'", true],
    'the token alone' => ['<p className="text-caption text-muted-foreground uppercase">', false],
    'another step' => ['<p className="text-sm font-semibold tracking-wide">', false],
]);

it('lets caption bring its own weight and tracking', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (! str_starts_with($path, 'components/ui/')
            && ! str_starts_with($path, 'components/landing/')
            && ! str_starts_with($path, 'components/blog/')
            && captionsWithTheirOwnLook((string) file_get_contents((string) $file)) !== []) {
            $offenders[] = $path;
        }
    }

    sort($offenders);

    expect($offenders)->toBe([]);
});

// Nothing reads below caption (13 px), the minimum of the system (tokens.json): Tailwind's text-xs (12 px) is out too, in
// counters, initials and the axis of a chart alike. components/ui is held to it by ShadcnAdjustmentsTest.
it('writes nothing below caption', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (! str_starts_with($path, 'components/landing/')
            && ! str_starts_with($path, 'components/blog/')
            && preg_match('/(?<![\w-])text-xs(?![\w-])/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $path;
        }
    }

    sort($offenders);

    expect($offenders)->toBe([]);
});

// Figtree goes in 400, 500 and 600 only (design-system.md, «Tipografía»): a 700 or heavier is not in the family we load.
it('never writes a weight above 600', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (! str_starts_with($path, 'components/landing/')
            && ! str_starts_with($path, 'components/blog/')
            && preg_match('/(?<![\w-])font-(?:bold|extrabold|black)(?![\w-])/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

// An unclassed <b> or <strong> takes the browser's `bolder`, 700 over body text, and Tailwind's preflight leaves it: the
// base of app.css sets them at 600, the heaviest Figtree the system uses.
it('sets b and strong at 600 in the base of app.css', function (): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/css/app.css'))
        ->toMatch('/^\\s*b,\\s*strong\\s*\\{\\s*@apply font-semibold;/m');
});

// The title of every portal screen is title-portal (26/34, 600, −0.01em), the person's own screens too (PersonHeading:
// the entry, the key, the proof, the account, Marcar with no network), with nothing beside it that changes its look.
it('titles the person\'s screens in title-portal', function (): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/humetria/person-heading.tsx'))
        ->toContain('<h1 className="text-title-portal text-balance">');
});

// The figure inside ArcMeter is a KPI figure (text-kpi) in the arch that holds one, and takes its tracking from the
// scale in the small one: −0.03em by hand drifted from the −0.01em of every other figure.
it('writes the figure of ArcMeter with the scale', function (): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/humetria/arc-meter.tsx'))
        ->not->toContain('tracking-[-0.03em]')
        ->not->toContain('text-[32px]');
});

// The title of a card or of a section of a page is card-title (18/26, 600), one step with its token (tokens.json): by hand
// it went with a 24, 26 or 28 px leading. A dialog or an empty state takes h3 (20/28, 600); a subtitle, h4 (18/26, 500).
it('titles every card and section with text-card-title', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (! str_starts_with($path, 'components/ui/')
            && ! str_starts_with($path, 'components/landing/')
            && ! str_starts_with($path, 'components/blog/')
            && preg_match('/<(?:h[2-6]|legend|summary)\b[^>]*className="[^"]*(?<![\w:-])text-lg(?![\w-])[^"]*(?<![\w:-])font-semibold(?![\w-])/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $path;
        }
    }

    sort($offenders);

    expect($offenders)->toBe([]);
});

/** @return list<string> the opening tags of the headings of a source that are a title in 600 at 14 or 16 px, or with no size of the scale */
function smallTitlesIn(string $source): array
{
    preg_match_all('/<(?:h[2-6]|legend|summary)\b[^>]*>/', $source, $tags);

    return array_values(array_filter($tags[0], fn (string $tag): bool => preg_match('/(?<![\w:-])font-semibold(?![\w-])/', $tag) === 1
        && (preg_match('/(?<![\w:-])text-(?:sm|base)(?![\w-])/', $tag) === 1
            || preg_match('/(?<![\w:-])text-(?:xs|sm|base|lg|xl|\dxl|caption|meta|lead|question|h1|h3|card-title|title-portal|report-title|kpi)(?![\w-])/', $tag) !== 1)));
}

/** A file that keeps a title in 600 under card-title, with the reason it is another step. */
const SMALL_TITLE_EXCEPTIONS = [
    'components/assistant/humi-header.tsx' => 'The name «Humi» in the bar of its chat, 16/20 beside its face, as the bar of a conversation names who speaks (humi/03-ui-spec.md): not the title of a card.',
    'components/complaints-public/follow-up-paused.tsx' => 'The first line of a Notice, the fact in bold before the rest (Alert.md): a notice speaks in its body, a card-title would make it a card.',
    'components/telework/written-sheet.tsx' => 'The written document of NOM-037 keeps the scale of its printed sheet, the same in the panel and in the portal: its sections in the body in 600.',
];

// A title in 600 at 14 or 16 px is the title of a card or of a block written in the wrong step (design-system.md,
// «Tipografía»): it goes in card-title (18/26, 600). The title of a row of a list is the body in 500 (font-medium), as
// UrgencyList, RouteTask and InspectionItem write it; a group label goes in caption.
it('titles a card or a block in card-title, never in 600 at 14 or 16 px', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (! str_starts_with($path, 'components/ui/')
            && ! str_starts_with($path, 'components/landing/')
            && ! str_starts_with($path, 'components/blog/')
            && ! array_key_exists($path, SMALL_TITLE_EXCEPTIONS)
            && smallTitlesIn((string) file_get_contents((string) $file)) !== []) {
            $offenders[] = $path;
        }
    }

    sort($offenders);

    expect($offenders)->toBe([]);
});

it('keeps only small title exceptions that still write one', function (string $path): void {
    expect(smallTitlesIn((string) file_get_contents(__DIR__.'/../../resources/js/'.$path)))->not->toBe([]);
})->with(array_keys(SMALL_TITLE_EXCEPTIONS));

it('recognises a small title and lets the steps of the scale through', function (string $source, bool $small): void {
    expect(smallTitlesIn($source) !== [])->toBe($small);
})->with([
    'text-sm' => ['<h2 id="week" className="text-sm font-semibold">', true],
    'text-base' => ['<h3 className="text-base font-semibold">', true],
    'no size' => ['<h3 className="font-semibold">', true],
    'multi-line legend' => ["<legend\n    className=\"px-1 text-base font-semibold\"\n>", true],
    'card-title' => ['<h2 className="text-card-title">', false],
    'h3 step' => ['<h2 className="text-h3">', false],
    'caption label' => ['<h2 className="text-caption text-muted-foreground uppercase">', false],
    'medium' => ['<h3 className="text-sm font-medium">', false],
]);

// lead (17/24, 400) is a phrase or the text of a large button, never a title (design-system.md, «Tipografía»): a heading,
// or a line of text in lead and 600, is a title written in the wrong step, and goes in card-title. A button keeps its 600.
it('never titles anything in lead', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);
        $source = (string) file_get_contents((string) $file);

        if (! str_starts_with($path, 'components/landing/')
            && ! str_starts_with($path, 'components/blog/')
            && (preg_match('/<h[1-6]\b[^>]*className="[^"]*(?<![\w-])text-lead(?![\w-])/', $source) === 1
                || preg_match('/<(?:p|span|b|strong)\b[^>]*className=(?:"|\{cn\(\s*\')[^"\']*(?<![\w-])text-lead(?![\w-])[^"\']*(?<![\w-])font-semibold(?![\w-])/', $source) === 1)) {
            $offenders[] = $path;
        }
    }

    sort($offenders);

    expect($offenders)->toBe([]);
});

// Opacity on a token (design-system.md, «Color»): a tint of a token at a fraction falls below the contrast its token pins,
// and in text or on the border of a control it can drop under 4.5:1 or 3:1. A surface takes a solid token; these are the
// only places a fraction stays, each with its reason.
const OPACITY_ON_TOKEN = '/(?<![\w\[-])(?:[a-z-]+:)*(?:bg|text|border|fill|stroke|ring|outline|divide|decoration)-[a-z][a-z0-9-]*\/\d+(?![\w\]])/';

/** A file that keeps a fraction of a token, the class it writes and the reason. */
const OPACITY_EXCEPTIONS = [
    'components/mobile-tab-bar.tsx' => ['bg-card/85', 'The frosted glass of the floating bar of the phone, over a backdrop blur: the page shows through it.'],
    'components/worker-access/portal-tab-bar.tsx' => ['bg-card/85', 'The frosted glass of the floating bar of the portal, over a backdrop blur.'],
    'hooks/use-zone-picker-map.ts' => ['fill-primary/15', 'The fill of a zone drawn on the map: the streets under it must be read.'],
    'hooks/use-zones-map.ts' => ['fill-primary/15', 'The fill of the zones on the map: the streets under them must be read.'],
    'components/attendance/qr-viewfinder.tsx' => ['bg-primary/10', 'The tint of the window over the live camera when a code is read: the picture must still show.'],
    'components/ui/sheet.tsx' => ['bg-foreground/32', 'The veil behind a side panel: the page behind dims, still in view.'],
    'components/demos/guide-dock.tsx' => ['bg-foreground/32', 'The veil behind the step of a demo guide on a phone, the same veil as a side panel: the page behind dims, still in view.'],
    'components/ui/dialog.tsx' => ['bg-black/48', 'The veil behind a dialog (Dialog.md): the page behind dims, still in view.'],
];

it('puts no fraction of a token on a surface, a text or a border, outside its exceptions', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (str_starts_with($path, 'components/landing/') || str_starts_with($path, 'components/blog/')) {
            continue;
        }

        preg_match_all(OPACITY_ON_TOKEN, (string) file_get_contents((string) $file), $matches);
        $kept = OPACITY_EXCEPTIONS[$path][0] ?? null;

        foreach ($matches[0] as $class) {
            // The dark veil of a side panel goes with its light one, and so does the one of the demo guide's step (outside
            // components/ui no raw black is written, so it dims with the dark background).
            $darkVeil = ['components/ui/sheet.tsx' => 'dark:bg-black/55', 'components/demos/guide-dock.tsx' => 'dark:bg-background/70'][$path] ?? null;

            if ($class !== $kept && $class !== $darkVeil) {
                $offenders[] = "{$path}: {$class}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('keeps only opacity exceptions that still write their fraction', function (string $path): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/'.$path))->toContain(OPACITY_EXCEPTIONS[$path][0]);
})->with(array_keys(OPACITY_EXCEPTIONS));

// Opacity on content (design-system.md, «Color»): a card, a text or the border of a control at a fraction of its opacity
// loses the same contrast as a token at a fraction. Fading in or out (opacity-0 and opacity-100) and a disabled control
// stay; these are the only other places, each decorative, with its reason.
const OPACITY_ON_CONTENT = '/(?<![\w\[-])((?:[a-z0-9\[\]=>_&*-]+:)*)opacity-(\d+)(?![\w\]])/';

/** A file that keeps an opacity on what it draws, and the reason. */
const CONTENT_OPACITY_EXCEPTIONS = [
    'components/demo-mark.tsx' => 'The DEMO watermark printed across the page: on paper it must not cover what it marks.',
    'layouts/auth/auth-promises.tsx' => 'The shapes drawn behind the promises of the access screens: decoration, no text and no control.',
    'layouts/auth/auth-company-aside.tsx' => 'The app icon of a company drawn large in the corner of its sign-in\'s side (M4 design): decoration, no text and no control.',
];

it('puts no fraction of opacity on content, outside fading, a disabled control and its exceptions', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (str_starts_with($path, 'components/landing/') || str_starts_with($path, 'components/blog/') || str_starts_with($path, 'components/ui/') || array_key_exists($path, CONTENT_OPACITY_EXCEPTIONS)) {
            continue;
        }

        preg_match_all(OPACITY_ON_CONTENT, (string) file_get_contents((string) $file), $matches, PREG_SET_ORDER);

        foreach ($matches as [$class, $variants, $value]) {
            if (! in_array($value, ['0', '100'], true) && ! str_contains($variants, 'disabled')) {
                $offenders[] = "{$path}: {$class}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('keeps only content opacity exceptions that still write one', function (string $path): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/'.$path))->toMatch('/opacity-(?!0\b|100\b)\d+/');
})->with(array_keys(CONTENT_OPACITY_EXCEPTIONS));

// The radii of the scale (design-system.md, «Espacio, forma y profundidad»): md 8, lg 10, xl 14 and full, sm 6 for the
// focus outline of an inline link, and `mark` (3 px) for every mark under 16 px (a swatch of a legend, a segment, a bar of
// a chart, a key), and `device` (32 px) for a drawing of a phone. Written by hand they went from 2 to 6 px for the same
// kind of mark, and from 26 to 36 px for the same phone. components/ui stays out, as above.
const RADIUS_BY_HAND = '/(?<![\w:-])(?:[a-z-]+:)*rounded(?:-[trblse]{1,2})?(?:-\[(?!inherit\])[^\]]+\]|-(?:2xl|3xl|xs)(?![\w-])|(?![\w-]))/';

it('rounds every corner with a radius of the scale', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);
        $source = (string) preg_replace('~^\s*(?://|/?\*).*$~m', '', (string) file_get_contents((string) $file));

        if (! str_starts_with($path, 'components/ui/')
            && ! str_starts_with($path, 'components/landing/')
            && ! str_starts_with($path, 'components/blog/')
            // Not a class: `'rounded'` there names tailwind-merge's group of radii, so a pill replaces the radius of the
            // piece it lands on (tests/js/lib/utils.test.ts). Exempted by the owner (2026-11-29).
            && $path !== 'lib/utils.ts'
            && preg_match(RADIUS_BY_HAND, $source) === 1) {
            $offenders[] = $path;
        }
    }

    sort($offenders);

    expect($offenders)->toBe([]);
});

it('puts the radius of a mark in the scale of app.css', function (): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/css/app.css'))->toContain('--radius-mark: 3px;');
});

// Figtree is the one family; font-mono is kept only for what a person copies or dictates character by character (the
// reference and the key of a complaint, an address, a support id, recovery codes), where every character takes the same
// room (design-system.md, «Tipografía»), and a `<code>` is in it already. It brings no tracking of its own: it is
// already wide.
it('writes font-mono without a tracking of its own', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (! str_starts_with($path, 'components/landing/')
            && preg_match('/["\'`][^"\'`\n]*(?:font-mono[^"\'`\n]*tracking-|tracking-[^"\'`\n]*font-mono)[^"\'`\n]*["\'`]|<code\b[^>]*\btracking-/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

it('draws every preview of a phone with the one radius of the device', function (string $path): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/'.$path))->toContain('rounded-device border-[6px] border-foreground');
})->with(['components/disclosure/content-phone.tsx', 'components/disclosure/share-preview.tsx', 'components/campaigns/invitation-preview.tsx']);

// Depth has two levels (design-system.md, «Espacio, forma y profundidad»): shadow-raised for what rises over the frame and
// shadow-float for what floats over the page, the handles of a zone on the map too. Tailwind's own shadows are neither.
// components/ui stays out, as above; the public site and the blog keep their own design.
it('lifts everything with the two shadows of the design system', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (! str_starts_with($path, 'components/ui/')
            && ! str_starts_with($path, 'components/landing/')
            && ! str_starts_with($path, 'components/blog/')
            && preg_match('/(?<![\w-])(?:[a-z-]+:)*shadow(?:-(?:xs|sm|md|lg|xl|2xl))?(?![\w-])/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $path;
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
